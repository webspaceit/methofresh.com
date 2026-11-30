<?php

namespace App\Models;

use App\Core\wsit_Model;

class wsit_ProductVariant extends wsit_Model
{
    protected string $table = 'product_variants';

    public function find(int $id): ?array
    {
        return $this->fetch("SELECT * FROM {$this->table} WHERE id = ?", [$id]);
    }

    /**
     * Sizes of one product, cheapest/smallest first.
     * $onlyActive = false is used by the admin form so a hidden size still
     * shows up for editing.
     */
    public function forProduct(int $productId, bool $onlyActive = true): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE product_id = ?";
        if ($onlyActive) {
            $sql .= ' AND active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, weight ASC, id ASC';
        return $this->fetchAll($sql, [$productId]);
    }

    /**
     * Replace a product's sizes with the rows posted from the admin form.
     * Rows that are completely empty are ignored (the form always has at
     * least one blank template row).
     */
    public function sync(int $productId, array $rows): void
    {
        $this->deleteRecord($this->table, ['product_id' => $productId]);

        $order = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $labelEn = trim((string)($row['label_en'] ?? ''));
            $labelBn = trim((string)($row['label_bn'] ?? ''));
            $weight  = max(0.0, (float)($row['weight'] ?? 0));
            $price   = max(0.0, (float)($row['price'] ?? 0));
            $sale    = (float)($row['sale_price'] ?? 0);

            if ($labelEn === '' && $labelBn === '' && $weight <= 0 && $price <= 0) {
                continue;
            }

            $this->insertRecord($this->table, [
                'product_id' => $productId,
                'label_en'   => $labelEn !== '' ? $labelEn : null,
                'label_bn'   => $labelBn !== '' ? $labelBn : null,
                'weight'     => $weight,
                'price'      => $price,
                'sale_price' => $sale > 0 ? $sale : null,
                'sort_order' => $order++,
                'active'     => 1,
            ]);
        }
    }

    /** Copy every size of one product onto another (used by "Duplicate"). */
    public function copyTo(int $fromProductId, int $toProductId): void
    {
        foreach ($this->forProduct($fromProductId, false) as $variant) {
            unset($variant['id'], $variant['created_at']);
            $variant['product_id'] = $toProductId;
            $this->insertRecord($this->table, $variant);
        }
    }
}
