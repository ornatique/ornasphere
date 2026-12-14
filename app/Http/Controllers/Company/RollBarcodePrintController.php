<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\ItemSet;
use App\Services\CompanyBranches;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RollBarcodePrintController extends Controller
{
    private function baseQuery(Request $request, Company $company): \Illuminate\Database\Eloquent\Builder
    {
        $companyIds = CompanyBranches::managementSelection($request, $company)->keys();

        return ItemSet::query()
            ->with(['item', 'pricingCompany'])
            ->whereIn('item_sets.company_id', $companyIds)
            ->where('item_sets.is_final', 1)
            ->whereNotNull('item_sets.qr_code')
            ->where('item_sets.qr_code', '<>', '');
    }

    private function applyFilters(\Illuminate\Database\Eloquent\Builder $query, Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $itemId = (int) $request->input('item_id', 0);
        if ($itemId > 0) {
            $query->where('item_sets.item_id', $itemId);
        }

        if (!$request->boolean('include_sold')) {
            $query->where('item_sets.is_sold', 0);
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('item_sets.qr_code', 'like', "%{$search}%")
                    ->orWhere('item_sets.barcode', 'like', "%{$search}%")
                    ->orWhere('item_sets.HUID', 'like', "%{$search}%")
                    ->orWhereHas('item', fn ($item) => $item->where('item_name', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    private function addQrImages($labels)
    {
        $writer = new PngWriter();
        return $labels->map(function (ItemSet $label) use ($writer) {
            $label->roll_print_code = trim((string) ($label->barcode ?: $label->qr_code));
            $qrResult = $writer->write(new QrCode((string) $label->qr_code));
            $label->roll_qr_data_uri = 'data:image/png;base64,' . base64_encode($qrResult->getString());
            return $label;
        })->filter(fn (ItemSet $label) => $label->roll_print_code !== '')->values();
    }

    public function index(Request $request, string $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $query = $this->applyFilters($this->baseQuery($request, $company), $request);
        $items = $query->orderByDesc('item_sets.id')->paginate(100)->withQueryString();

        $itemOptions = \App\Models\Item::query()
            ->whereIn('company_id', CompanyBranches::managementSelection($request, $company)->keys())
            ->where('jobwork_item_type', 'finish')
            ->orderBy('item_name')
            ->get(['id', 'item_name']);

        return view('company.roll_barcode_print.index', compact('company', 'items', 'itemOptions'));
    }

    public function print(Request $request, string $slug, bool $apiPrintMode = false)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $data = $request->validate([
            'scope' => ['required', 'in:selected,filtered'],
            'item_set_ids' => ['nullable', 'array', 'max:5000'],
            'item_set_ids.*' => ['integer', 'min:1'],
            'ids' => ['nullable', 'array', 'max:5000'],
            'ids.*' => ['integer', 'min:1'],
            'item_id' => ['nullable', 'integer', 'min:0'],
            'search' => ['nullable', 'string', 'max:100'],
            'include_sold' => ['nullable', 'boolean'],
        ]);

        // The existing Label Printing screen sends its checked QR/item-set IDs.
        // Keep those exact selected labels and its branch scope for this format.
        if (!empty($data['ids'])) {
            $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->values();
            $companyIds = CompanyBranches::managementSelection($request, $company)->keys();
            $found = ItemSet::query()
                ->with(['item', 'pricingCompany'])
                ->whereIn('company_id', $companyIds)
                ->whereIn('id', $ids)
                ->where('is_final', 1)
                ->whereNotNull('qr_code')
                ->get()
                ->keyBy('id');
            $labels = $ids->map(fn ($id) => $found->get($id))->filter()->values();
        } else {
            $query = $this->applyFilters($this->baseQuery($request, $company), $request);
            if ($data['scope'] === 'selected') {
            $ids = collect($data['item_set_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            if ($ids->isEmpty()) {
                throw ValidationException::withMessages(['item_set_ids' => 'Select at least one label to print.']);
            }
            $query->whereIn('item_sets.id', $ids);
            }

            $labels = $query->orderByDesc('item_sets.id')->limit(5001)->get();
        }
        if ($labels->isEmpty()) {
            throw ValidationException::withMessages(['scope' => 'No barcode labels matched your selection.']);
        }
        if ($labels->count() > 5000) {
            throw ValidationException::withMessages(['scope' => 'A print batch can contain up to 5,000 labels. Narrow the filters and print another batch.']);
        }

        $labels = $this->addQrImages($labels);

        if ($labels->isEmpty()) {
            throw ValidationException::withMessages(['scope' => 'The selected labels do not have a printable barcode.']);
        }

        $managementBranchIds = CompanyBranches::managementSelection($request, $company)->keys()->map(fn ($id) => (int) $id)->values();
        $labelIds = $labels->pluck('id')->map(fn ($id) => (int) $id)->values();

        return view('company.roll_barcode_print.preview', compact('company', 'labels', 'labelIds', 'managementBranchIds', 'apiPrintMode'));
    }

    public function executePrint(Request $request, string $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:5000'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);
        $companyIds = CompanyBranches::managementSelection($request, $company)->keys();
        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $found = ItemSet::query()
            ->with(['item', 'pricingCompany'])
            ->whereIn('company_id', $companyIds)
            ->whereIn('id', $ids)
            ->where('is_final', 1)
            ->whereNotNull('qr_code')
            ->get()
            ->keyBy('id');
        $labels = $ids->map(fn ($id) => $found->get($id))->filter()->values();

        if ($labels->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'No printable labels were found for this company or branch.']);
        }

        $labels = $this->addQrImages($labels);
        if ($labels->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'The selected labels do not have printable barcode data.']);
        }

        ItemSet::whereIn('id', $labels->pluck('id'))
            ->whereIn('company_id', $companyIds)
            ->where('is_final', 1)
            ->whereNull('printed_at')
            ->update(['is_printed' => 1, 'printed_at' => now()]);

        $rollHeightMm = $labels->count() * 11;
        for ($sticker = 1; $sticker < $labels->count(); $sticker++) {
            $gapMm = in_array($sticker % 6, [0, 3], true) ? 3.9 : ($sticker % 6 === 5 ? 2.8 : 2.5);
            $rollHeightMm += $gapMm;
        }

        return view('company.roll_barcode_print.print', compact('company', 'labels', 'rollHeightMm'));
    }

    /** Generate a PDF using the same continuous 80 mm roll layout as print.blade.php. */
    public function pdf(Request $request, string $slug, bool $inline = false, bool $asJsonBytes = false)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);

        $companyIds = CompanyBranches::managementSelection($request, $company)->keys();
        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->values();
        $found = ItemSet::query()
            ->with(['item'])
            ->whereIn('company_id', $companyIds)
            ->whereIn('id', $ids)
            ->where('is_final', 1)
            ->whereNotNull('qr_code')
            ->where('qr_code', '<>', '')
            ->get()
            ->keyBy('id');

        if ($found->count() !== $ids->count()) {
            throw ValidationException::withMessages(['ids' => 'Select printable labels belonging to the selected companies.']);
        }

        $labels = $this->addQrImages($ids->map(fn ($id) => $found->get($id))->values());
        if ($labels->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'The selected labels do not have printable barcode data.']);
        }

        $rollHeightMm = 0;
        foreach ($labels as $index => $label) {
            $label->roll_top_mm = $rollHeightMm;
            $rollHeightMm += 11;
            if ($index < $labels->count() - 1) {
                $sticker = $index + 1;
                $rollHeightMm += in_array($sticker % 6, [0, 3], true) ? 3.9 : ($sticker % 6 === 5 ? 2.8 : 2.5);
            }
        }

        $widthPoints = 80 * 72 / 25.4;
        $heightPoints = $rollHeightMm * 72 / 25.4;
        $filename = 'roll_barcode_labels.pdf';
        $pdf = Pdf::loadView('company.roll_barcode_print.pdf', compact('company', 'labels', 'rollHeightMm'))
            ->setPaper([0, 0, $widthPoints, $heightPoints]);

        if ($asJsonBytes) {
            return [
                'file_name' => $filename,
                'mime_type' => 'application/pdf',
                'label_count' => $labels->count(),
                'page_width_mm' => 80,
                'page_height_mm' => round($rollHeightMm, 2),
                'bytes' => $pdf->output(),
            ];
        }

        return $inline ? $pdf->stream($filename) : $pdf->download($filename);
    }
}
