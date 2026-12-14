ALTER TABLE `item_sets`
ADD COLUMN `sale_price` DECIMAL(15,2) NULL;

ALTER TABLE `sale_items`
ADD COLUMN `sale_price` DECIMAL(15,2) NULL;

ALTER TABLE `approval_items`
ADD COLUMN `sale_price` DECIMAL(15,2) NULL;

ALTER TABLE approval_items
ADD COLUMN sale_price DECIMAL(15,2) NULL AFTER total_amount;

//this one i ass tehsale_price 

ALTER TABLE `item_sets`
  ADD COLUMN `quantity` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `net_weight`,
  ADD COLUMN `available_quantity` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `quantity`;

ALTER TABLE `approval_items`
  ADD COLUMN `qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `item_id`;

ALTER TABLE `sale_carts`
  ADD COLUMN `qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `itemset_id`;

ALTER TABLE `approval_carts`
  ADD COLUMN `qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `itemset_id`;

ALTER TABLE `return_carts`
  ADD COLUMN `qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `approval_item_id`;

ALTER TABLE `sale_return_items`
  ADD COLUMN `qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `return_amount`;
//

UPDATE `item_sets`
SET `available_quantity` =
  CASE WHEN `is_sold` = 1 THEN 0 ELSE `quantity` END;
//
UPDATE `sale_return_items` AS sri
JOIN `sale_items` AS si ON si.`id` = sri.`sale_item_id`
SET sri.`qty` = GREATEST(1, COALESCE(si.`qty`, 1))
WHERE sri.`qty` = 1;   : note retirved
//
UPDATE `sale_return_items` AS sri
JOIN `approval_items` AS ai ON ai.`id` = sri.`approval_item_id`
SET sri.`qty` = GREATEST(1, COALESCE(ai.`qty`, 1))
WHERE sri.`qty` = 1; note retirved
// 
ALTER TABLE `companies`
    ADD COLUMN `wholesale_price_enabled` TINYINT(1) NOT NULL DEFAULT 0; note retirved

ALTER TABLE `item_sets`
    ADD COLUMN `wholesale_price` DECIMAL(15,2) NULL AFTER `sale_price`; note retirved
//

ALTER TABLE `worker_access_logs`
ADD COLUMN `allowed_radius_meters` INT UNSIGNED NULL
AFTER `distance_meters`;

//
ALTER TABLE `password_set_tokens`
ADD COLUMN `used_at` TIMESTAMP NULL DEFAULT NULL AFTER `expires_at`; : duplicate view
//
ALTER TABLE `sales`
ADD COLUMN `price_mode` VARCHAR(16) NOT NULL DEFAULT 'sale'
AFTER `show_previous_bills`;
//
CREATE TABLE managed_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    order_date DATE NOT NULL,
    remarks TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,


    PRIMARY KEY (id),
    INDEX managed_orders_company_id_order_date_index
        (company_id, order_date),


    CONSTRAINT managed_orders_company_id_foreign
        FOREIGN KEY (company_id) REFERENCES companies (id),


    CONSTRAINT managed_orders_customer_id_foreign
        FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;



//changes  on 25/11/2026
CREATE TABLE managed_order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    managed_order_id BIGINT UNSIGNED NOT NULL,
    item_set_id BIGINT UNSIGNED NOT NULL,
    item_name VARCHAR(255) NOT NULL,
    huid VARCHAR(255) NULL,
    qr_code VARCHAR(255) NULL,
    quantity INT UNSIGNED NOT NULL,
    gross_weight DECIMAL(15,3) NOT NULL DEFAULT 0,
    net_weight DECIMAL(15,3) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,


    PRIMARY KEY (id),
    UNIQUE KEY managed_order_items_managed_order_id_item_set_id_unique
        (managed_order_id, item_set_id),


    CONSTRAINT managed_order_items_company_id_foreign
        FOREIGN KEY (company_id) REFERENCES companies (id),


    CONSTRAINT managed_order_items_managed_order_id_foreign
        FOREIGN KEY (managed_order_id) REFERENCES managed_orders (id)
        ON DELETE CASCADE,


    CONSTRAINT managed_order_items_item_set_id_foreign
        FOREIGN KEY (item_set_id) REFERENCES item_sets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


//

ALTER TABLE managed_order_items
    ADD COLUMN other_weight DECIMAL(24,3) NULL,
    ADD COLUMN purity DECIMAL(24,3) NULL,
    ADD COLUMN waste_percent DECIMAL(24,3) NULL,
    ADD COLUMN net_purity DECIMAL(24,3) NULL,
    ADD COLUMN total_fine_weight DECIMAL(24,3) NULL,
    ADD COLUMN metal_rate DECIMAL(24,2) NULL,
    ADD COLUMN metal_amount DECIMAL(24,2) NULL,
    ADD COLUMN labour_rate DECIMAL(24,2) NULL,
    ADD COLUMN labour_amount DECIMAL(24,2) NULL,
    ADD COLUMN other_amount DECIMAL(24,2) NULL,
    ADD COLUMN sale_price DECIMAL(24,2) NULL,
    ADD COLUMN total_amount DECIMAL(24,2) NULL,
    ADD COLUMN remarks VARCHAR(1000) NULL;

ALTER TABLE managed_orders ADD COLUMN price_mode VARCHAR(16) NULL;
//


ALTER TABLE sale_return_items
    ADD COLUMN itemset_id BIGINT UNSIGNED NULL,
    ADD COLUMN product_id BIGINT UNSIGNED NULL;

    

CREATE TABLE `casting_bhuko_issues` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT UNSIGNED NOT NULL,
    `vacuum_voucher_id` BIGINT UNSIGNED NOT NULL,
    `job_worker_id` BIGINT UNSIGNED NOT NULL,
    `bhuko_used` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    `issued_by` BIGINT UNSIGNED NULL,
    `issued_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,

    PRIMARY KEY (`id`),
    UNIQUE KEY `casting_bhuko_issue_voucher_unique` (`company_id`, `vacuum_voucher_id`),
    KEY `casting_bhuko_issues_company_worker_index` (`company_id`, `job_worker_id`),

    CONSTRAINT `casting_bhuko_issues_company_fk`
        FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `casting_bhuko_issues_voucher_fk`
        FOREIGN KEY (`vacuum_voucher_id`) REFERENCES `vacuum_vouchers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `casting_bhuko_issues_worker_fk`
        FOREIGN KEY (`job_worker_id`) REFERENCES `job_workers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `casting_bhuko_issues_user_fk`
        FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


ALTER TABLE `jobwork_issues`
    ADD COLUMN `casting_voucher_id` BIGINT UNSIGNED NULL AFTER `job_worker_id`,
    ADD CONSTRAINT `jobwork_issues_casting_voucher_id_foreign`
        FOREIGN KEY (`casting_voucher_id`)
        REFERENCES `vacuum_vouchers` (`id`)
        ON DELETE RESTRICT;

ALTER TABLE `jobwork_issues`
    ADD COLUMN `casting_voucher_id` BIGINT UNSIGNED NULL AFTER `job_worker_id`,
    ADD CONSTRAINT `jobwork_issues_casting_voucher_id_foreign`
        FOREIGN KEY (`casting_voucher_id`)
        REFERENCES `vacuum_vouchers` (`id`)
        ON DELETE RESTRICT;

// report   related  permsioon add 02/12/2026
INSERT INTO permissions (name, guard_name, company_id, created_at, updated_at)
SELECT p.name, 'web', NULL, NOW(), NOW()
FROM (
    SELECT 'report-approval-summary-view' AS name
    UNION ALL
    SELECT 'report-approval-return-register-view'
) AS p
WHERE NOT EXISTS (
    SELECT 1
    FROM permissions existing
    WHERE existing.name = p.name
      AND existing.guard_name = 'web'
);

CREATE TABLE `jobwork_issue_casting_allocations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT UNSIGNED NOT NULL,
    `jobwork_issue_id` BIGINT UNSIGNED NOT NULL,
    `casting_voucher_id` BIGINT UNSIGNED NOT NULL,
    `allocated_weight` DECIMAL(15,3) NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `jica_company_issue_voucher_unique`
        (`company_id`, `jobwork_issue_id`, `casting_voucher_id`),
    KEY `jica_company_voucher_index` (`company_id`, `casting_voucher_id`),
    CONSTRAINT `jica_company_fk`
        FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `jica_jobwork_issue_fk`
        FOREIGN KEY (`jobwork_issue_id`) REFERENCES `jobwork_issues` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `jica_casting_voucher_fk`
        FOREIGN KEY (`casting_voucher_id`) REFERENCES `vacuum_vouchers` (`id`)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO `jobwork_issue_casting_allocations`
    (`company_id`, `jobwork_issue_id`, `casting_voucher_id`,
     `allocated_weight`, `created_at`, `updated_at`)
SELECT
    ji.company_id,
    ji.id,
    ji.casting_voucher_id,
    SUM(jii.net_wt),
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP
FROM jobwork_issues AS ji
JOIN jobwork_issue_items AS jii
    ON jii.jobwork_issue_id = ji.id
JOIN items AS item
    ON item.id = jii.item_id
   AND item.company_id = ji.company_id
WHERE ji.casting_voucher_id IS NOT NULL
  AND LOWER(item.jobwork_item_type) = 'raw'
GROUP BY ji.company_id, ji.id, ji.casting_voucher_id;



ALTER TABLE `casting_metal_issue_items`
    ADD COLUMN `other_metal_item_id` BIGINT UNSIGNED NULL AFTER `other_metal`,
    ADD CONSTRAINT `casting_metal_issue_items_other_metal_item_id_foreign`
        FOREIGN KEY (`other_metal_item_id`)
        REFERENCES `items` (`id`)
        ON DELETE SET NULL;

ALTER TABLE `jobwork_raw_stock_allocations`
  ADD COLUMN `direct_receive_item_id` BIGINT UNSIGNED NULL AFTER `voucher_item_id`,
  ADD CONSTRAINT `raw_issue_direct_receive_fk`
    FOREIGN KEY (`direct_receive_item_id`)
    REFERENCES `jobwork_receive_items` (`id`)
    ON DELETE RESTRICT,
  ADD UNIQUE KEY `raw_issue_direct_receive_unique`
    (`jobwork_issue_id`, `direct_receive_item_id`);


// 07/12/2026
    ALTER TABLE `casting_bhuko_issues`
    ADD COLUMN `source_vacuum_voucher_id` BIGINT UNSIGNED NULL
    AFTER `vacuum_voucher_id`;

UPDATE `casting_bhuko_issues`
SET `source_vacuum_voucher_id` = `vacuum_voucher_id`
WHERE `source_vacuum_voucher_id` IS NULL;

ALTER TABLE `casting_bhuko_issues`
    ADD CONSTRAINT `casting_bhuko_issues_source_voucher_foreign`
    FOREIGN KEY (`source_vacuum_voucher_id`)
    REFERENCES `vacuum_vouchers` (`id`)
    ON DELETE SET NULL;
  

    ALTER TABLE `vacuum_vouchers`
ADD COLUMN `casting_jobwork_reason` TEXT NULL AFTER `remarks`;

ALTER TABLE `sale_items`
MODIFY COLUMN `purity` DECIMAL(6,3) NOT NULL;


ALTER TABLE `items`
    ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`;

CREATE TABLE `casting_worker_silver_ledger` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT UNSIGNED NOT NULL,
    `job_worker_id` BIGINT UNSIGNED NOT NULL,
    `source_type` VARCHAR(24) NOT NULL,
    `source_id` BIGINT UNSIGNED NOT NULL,
    `entry_type` ENUM('debit', 'credit') NOT NULL,
    `weight` DECIMAL(15,3) NOT NULL,
    `description` VARCHAR(500) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `casting_worker_silver_source_unique`
        (`company_id`, `source_type`, `source_id`),
    KEY `casting_worker_silver_balance_index`
        (`company_id`, `job_worker_id`, `entry_type`),
    CONSTRAINT `casting_worker_silver_company_fk`
        FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `casting_worker_silver_worker_fk`
        FOREIGN KEY (`job_worker_id`) REFERENCES `job_workers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `casting_worker_silver_user_fk`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



UPDATE `items`
SET `is_system` = 1,
    `metal` = 'bhuko',
    `jobwork_item_type` = 'raw',
    `is_active` = 1,
    `updated_at` = NOW()
WHERE LOWER(TRIM(`item_name`)) = 'bhuko';



INSERT INTO `items`
    (`company_id`, `item_name`, `item_code`, `metal`, `jobwork_item_type`,
     `is_active`, `is_system`, `created_at`, `updated_at`)
SELECT
    c.`id`,
    'Bhuko',
    CONCAT('BHUKO-', c.`id`),
    'bhuko',
    'raw',
    1,
    1,
    NOW(),
    NOW()
FROM `companies` c
WHERE NOT EXISTS (
    SELECT 1
    FROM `items` i
    WHERE i.`company_id` = c.`id`
      AND LOWER(TRIM(i.`item_name`)) = 'bhuko'
);

ALTER TABLE `items`
    ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0;

    ALTER TABLE `items`
    ADD COLUMN `opening_balance_weight` DECIMAL(15,3) NOT NULL DEFAULT 0,
    ADD COLUMN `opening_balance_side` ENUM('dr', 'cr') NOT NULL DEFAULT 'dr';


    UPDATE `items`
SET `opening_balance_side` =
    CASE
        WHEN `opening_balance_side` = 'dr' THEN 'cr'
        ELSE 'dr'
    END;

ALTER TABLE `items`
    ALTER COLUMN `opening_balance_side` SET DEFAULT 'cr';

ALTER TABLE `jobwork_issues`
    ADD COLUMN `source_receive_id` BIGINT UNSIGNED NULL,
    ADD CONSTRAINT `jobwork_issues_source_receive_id_foreign`
        FOREIGN KEY (`source_receive_id`)
        REFERENCES `jobwork_receives` (`id`)
        ON DELETE RESTRICT;
