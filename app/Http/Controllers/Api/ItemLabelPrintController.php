<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ItemSet;
use App\Services\CompanyBranches;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ItemLabelPrintController extends Controller
{
    public function pdf(Request $request)
    {
        return $this->renderPdf($request, 'download');
    }

    public function preview(Request $request)
    {
        return $this->renderPdf($request, 'preview');
    }

    public function renderPdf(Request $request, string $action)
    {
        $request = clone $request;
        $request->merge(['label_format' => \App\Services\LabelPrintFormat::resolve($request->input('label_format', 'compact'))]);
        $companies = CompanyBranches::apiManagementSelection($request);
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct',
            'label_format' => 'sometimes|in:compact,double_barcode,double_barcode_price,double_details',
            'start_position' => 'sometimes|integer|min:1|max:22',
        ]);
        $count = ItemSet::whereIn('company_id', $companies->keys())->whereIn('id', $validated['ids'])
            ->where('is_final', 1)->whereNotNull('qr_code')->count();
        if ($count !== count($validated['ids'])) throw ValidationException::withMessages(['ids'=>'Select printable labels belonging to the selected companies.']);
        $printRequest = clone $request;
        $printRequest->merge(['management_branches'=>$companies->keys()->all(), 'print_action'=>$action]);
        return app(\App\Http\Controllers\Company\ItemSetController::class)->printPdf($printRequest, $companies->first()->slug);
    }

    public function roll(Request $request)
    {
        return $this->rollPreview($request);
    }

    public function rollPreview(Request $request)
    {
        $request = clone $request;
        $request->merge(['label_format' => 'roll_barcode']);
        $companies = CompanyBranches::apiManagementSelection($request);
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|min:1',
        ]);

        return $this->renderRoll($request, $validated, $companies, false);
    }

    public function rollExecute(Request $request)
    {
        $request = clone $request;
        $request->merge(['label_format' => 'roll_barcode']);
        $companies = CompanyBranches::apiManagementSelection($request);
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|min:1',
        ]);

        return $this->renderRoll($request, $validated, $companies, true);
    }

    public function rollPdf(Request $request)
    {
        return $this->rollPdfJson($request);
    }

    public function rollPdfDownload(Request $request)
    {
        return $this->renderRollPdf($request, false);
    }

    public function rollPdfPreview(Request $request)
    {
        return $this->renderRollPdf($request, true);
    }

    public function rollPdfJson(Request $request)
    {
        $request = clone $request;
        $request->merge(['label_format' => 'roll_barcode']);
        $companies = CompanyBranches::apiManagementSelection($request);
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|min:1',
        ]);

        $printRequest = clone $request;
        $printRequest->merge([
            'management_branches' => $companies->keys()->all(),
            'ids' => $validated['ids'],
        ]);

        $pdf = app(\App\Http\Controllers\Company\RollBarcodePrintController::class)
            ->pdf($printRequest, $companies->first()->slug, false, true);

        return response()->json([
            'success' => true,
            'message' => 'Roll barcode PDF generated successfully.',
            'data' => [
                'file_name' => $pdf['file_name'],
                'mime_type' => $pdf['mime_type'],
                'encoding' => 'base64',
                'label_count' => $pdf['label_count'],
                'page_width_mm' => $pdf['page_width_mm'],
                'page_height_mm' => $pdf['page_height_mm'],
                'pdf_base64' => base64_encode($pdf['bytes']),
            ],
        ]);
    }

    private function renderRollPdf(Request $request, bool $inline)
    {
        $request = clone $request;
        $request->merge(['label_format' => 'roll_barcode']);
        $companies = CompanyBranches::apiManagementSelection($request);
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|min:1',
        ]);

        $printRequest = clone $request;
        $printRequest->merge([
            'management_branches' => $companies->keys()->all(),
            'ids' => $validated['ids'],
        ]);

        return app(\App\Http\Controllers\Company\RollBarcodePrintController::class)
            ->pdf($printRequest, $companies->first()->slug, $inline);
    }

    private function renderRoll(Request $request, array $validated, $companies, bool $execute)
    {
        $ids = $validated['ids'];
        $count = ItemSet::whereIn('company_id', $companies->keys())
            ->whereIn('id', $ids)
            ->where('is_final', 1)
            ->whereNotNull('qr_code')
            ->where('qr_code', '<>', '')
            ->count();

        if ($count !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'Select printable labels belonging to the selected companies.']);
        }

        $printRequest = clone $request;
        $printRequest->merge([
            'management_branches' => $companies->keys()->all(),
            'scope' => 'selected',
            'ids' => $ids,
        ]);

        $controller = app(\App\Http\Controllers\Company\RollBarcodePrintController::class);

        return $execute
            ? $controller->executePrint($printRequest, $companies->first()->slug)
            : $controller->print($printRequest, $companies->first()->slug, true);
    }
}
