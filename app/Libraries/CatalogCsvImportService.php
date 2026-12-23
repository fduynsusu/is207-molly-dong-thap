<?php

namespace App\Libraries;

use App\Models\SkuModel;
use App\Models\StockMovementModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use RuntimeException;
use Throwable;

/**
 * Validates and imports catalog products/SKUs/stocks and farm-level stock CSV files
 * with line-by-line error reporting and atomic database transactions.
 */
class CatalogCsvImportService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Import full catalog CSV (categories, products, images, SKUs, B2B prices, and farm stocks).
     * Required columns: category_name, product_name, sku_code, sale_unit, unit_price.
     * Optional columns: description, grade, b2b_price, image_url, farm_1_stock, farm_2_stock, farm_3_stock...
     *
     * @return array{ok:bool, imported:int, errors:list<string>}
     */
    public function importCatalogCsv(string $filePath, ?int $performedBy = null, string $reason = 'Import CSV hàng hóa'): array
    {
        $parsed = $this->readCsvRows($filePath);
        if (! $parsed['ok']) {
            return ['ok' => false, 'imported' => 0, 'errors' => $parsed['errors']];
        }

        $headers = $parsed['headers'];
        $rows    = $parsed['rows'];

        $required = ['category_name', 'product_name', 'sku_code', 'sale_unit', 'unit_price'];
        $missing  = array_diff($required, $headers);
        if ($missing !== []) {
            return [
                'ok'       => false,
                'imported' => 0,
                'errors'   => ['File CSV thiếu cột bắt buộc: ' . implode(', ', $missing) . '.'],
            ];
        }

        // Identify any farm_<id>_stock columns present in the CSV header.
        $farmColumns = [];
        $validFarms  = array_column(
            $this->db->table('farms')->select('id')->get()->getResultArray(),
            'id'
        );
        $validFarmMap = array_flip(array_map('intval', $validFarms));

        $errors = [];
        foreach ($headers as $col) {
            if (preg_match('/^farm_(\d+)_stock$/', $col, $matches) === 1) {
                $farmId = (int) $matches[1];
                if (! isset($validFarmMap[$farmId])) {
                    $errors[] = "Cột '{$col}' tham chiếu trại #{$farmId} không tồn tại trong hệ thống.";
                } else {
                    $farmColumns[$col] = $farmId;
                }
            }
        }

        // Preload existing SKU codes to detect DB duplicates.
        $existingSkus = [];
        foreach ($this->db->table('skus')->select('sku_code')->get()->getResultArray() as $row) {
            $existingSkus[mb_strtoupper((string) $row['sku_code'])] = true;
        }

        $seenSkusInFile = [];
        $validatedRows  = [];

        foreach ($rows as $entry) {
            $lineNo = $entry['line'];
            $data   = $entry['data'];

            $categoryName = trim((string) ($data['category_name'] ?? ''));
            $productName  = trim((string) ($data['product_name'] ?? ''));
            $skuCode      = mb_strtoupper(trim((string) ($data['sku_code'] ?? '')));
            $saleUnit     = mb_strtolower(trim((string) ($data['sale_unit'] ?? '')));
            $unitPriceRaw = trim((string) ($data['unit_price'] ?? ''));
            $b2bPriceRaw  = trim((string) ($data['b2b_price'] ?? ''));
            $description  = trim((string) ($data['description'] ?? ''));
            $grade        = trim((string) ($data['grade'] ?? ''));
            $imageUrl     = trim((string) ($data['image_url'] ?? ''));

            $rowErrors = [];

            if ($categoryName === '' || $productName === '' || $skuCode === '' || $saleUnit === '' || $unitPriceRaw === '') {
                $rowErrors[] = "Dòng {$lineNo}: Thiếu trường bắt buộc (category_name, product_name, sku_code, sale_unit hoặc unit_price).";
            }

            if ($skuCode !== '') {
                if (isset($seenSkusInFile[$skuCode])) {
                    $rowErrors[] = "Dòng {$lineNo}: Trùng mã SKU '{$skuCode}' trong file CSV (đã xuất hiện ở dòng {$seenSkusInFile[$skuCode]}).";
                } elseif (isset($existingSkus[$skuCode])) {
                    $rowErrors[] = "Dòng {$lineNo}: Trùng mã SKU '{$skuCode}' đã tồn tại trong hệ thống.";
                }
                $seenSkusInFile[$skuCode] = $lineNo;
            }

            if ($saleUnit !== '' && ! in_array($saleUnit, SkuModel::VALID_UNITS, true)) {
                $rowErrors[] = "Dòng {$lineNo}: Quy cách bán '{$saleUnit}' không hợp lệ (chỉ nhận: con, cap, bo).";
            }

            if ($unitPriceRaw !== '' && (! is_numeric($unitPriceRaw) || (float) $unitPriceRaw <= 0)) {
                $rowErrors[] = "Dòng {$lineNo}: Giá bán lẻ '{$unitPriceRaw}' phải là số dương.";
            }

            $b2bPrice = null;
            if ($b2bPriceRaw !== '') {
                if (! is_numeric($b2bPriceRaw) || (float) $b2bPriceRaw <= 0) {
                    $rowErrors[] = "Dòng {$lineNo}: Giá sỉ B2B '{$b2bPriceRaw}' phải là số dương.";
                } else {
                    $b2bPrice = number_format((float) $b2bPriceRaw, 2, '.', '');
                }
            }

            $stocks = [];
            foreach ($farmColumns as $col => $farmId) {
                $rawStock = trim((string) ($data[$col] ?? ''));
                if ($rawStock === '') {
                    continue;
                }
                if (! preg_match('/^-?\d+$/', $rawStock)) {
                    $rowErrors[] = "Dòng {$lineNo}: Tồn kho '{$col}' phải là số nguyên.";
                    continue;
                }
                $qty = (int) $rawStock;
                if ($qty < 0) {
                    $rowErrors[] = "Dòng {$lineNo}: Tồn kho '{$col}' không được âm ({$qty}).";
                    continue;
                }
                $stocks[$farmId] = $qty;
            }

            if ($rowErrors !== []) {
                array_push($errors, ...$rowErrors);
                continue;
            }

            $validatedRows[] = [
                'category_name' => $categoryName,
                'product_name'  => $productName,
                'description'   => $description,
                'sku_code'      => $skuCode,
                'sale_unit'     => $saleUnit,
                'grade'         => $grade !== '' ? $grade : null,
                'unit_price'    => number_format((float) $unitPriceRaw, 2, '.', ''),
                'b2b_price'     => $b2bPrice,
                'image_url'     => $imageUrl,
                'stocks'        => $stocks,
            ];
        }

        if ($errors !== []) {
            return ['ok' => false, 'imported' => 0, 'errors' => $errors];
        }

        $categoryCache = [];
        foreach ($this->db->table('categories')->get()->getResultArray() as $cat) {
            $categoryCache[mb_strtolower($cat['name'])] = (int) $cat['id'];
        }

        $productCache = [];
        foreach ($this->db->table('products')->get()->getResultArray() as $prod) {
            $key                = $prod['category_id'] . '|' . mb_strtolower($prod['name']);
            $productCache[$key] = (int) $prod['id'];
        }

        $imageCache = [];
        $now        = date('Y-m-d H:i:s');
        $batchUid   = bin2hex(random_bytes(8));
        $imported   = 0;

        $this->db->transBegin();
        try {
            foreach ($validatedRows as $idx => $item) {
                $catKey = mb_strtolower($item['category_name']);
                if (! isset($categoryCache[$catKey])) {
                    $this->db->table('categories')->insert(['name' => $item['category_name']]);
                    $categoryCache[$catKey] = (int) $this->db->insertID();
                }
                $categoryId = $categoryCache[$catKey];

                $prodKey = $categoryId . '|' . mb_strtolower($item['product_name']);
                if (! isset($productCache[$prodKey])) {
                    $this->db->table('products')->insert([
                        'category_id' => $categoryId,
                        'name'        => $item['product_name'],
                        'description' => $item['description'] !== '' ? $item['description'] : null,
                        'is_active'   => 1,
                    ]);
                    $productCache[$prodKey] = (int) $this->db->insertID();
                }
                $productId = $productCache[$prodKey];

                if ($item['image_url'] !== '' && ! isset($imageCache[$productId])) {
                    $existingImg = $this->db->table('product_images')
                        ->where('product_id', $productId)
                        ->countAllResults();
                    if ($existingImg === 0) {
                        $this->db->table('product_images')->insert([
                            'product_id' => $productId,
                            'image_url'  => $item['image_url'],
                            'sort_order' => 0,
                        ]);
                    }
                    $imageCache[$productId] = true;
                }

                $this->db->table('skus')->insert([
                    'product_id' => $productId,
                    'sku_code'   => $item['sku_code'],
                    'sale_unit'  => $item['sale_unit'],
                    'grade'      => $item['grade'],
                    'unit_price' => $item['unit_price'],
                    'is_active'  => 1,
                ]);
                $skuId = (int) $this->db->insertID();

                if ($item['b2b_price'] !== null) {
                    $this->db->table('b2b_prices')->insert([
                        'sku_id'     => $skuId,
                        'unit_price' => $item['b2b_price'],
                    ]);
                }

                foreach ($item['stocks'] as $farmId => $qty) {
                    $this->db->table('farm_stocks')->insert([
                        'farm_id'        => $farmId,
                        'sku_id'         => $skuId,
                        'stock_quantity' => $qty,
                    ]);

                    if ($qty > 0) {
                        $this->db->table('stock_movements')->insert([
                            'farm_id'             => $farmId,
                            'sku_id'              => $skuId,
                            'order_allocation_id' => null,
                            'movement_type'       => StockMovementModel::TYPE_ADJUST,
                            'quantity_delta'      => $qty,
                            'performed_by'        => ($performedBy !== null && $performedBy > 0) ? $performedBy : null,
                            'inspection_note'     => $reason,
                            'idempotency_key'     => "ADJUST:CSV:{$batchUid}:{$idx}:{$farmId}",
                            'created_at'          => $now,
                        ]);
                    }
                }

                $imported++;
            }

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Lỗi giao dịch khi lưu dữ liệu CSV.');
            }

            return ['ok' => true, 'imported' => $imported, 'errors' => []];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            return ['ok' => false, 'imported' => 0, 'errors' => [$exception->getMessage()]];
        }
    }

    /**
     * Import farm stock snapshot CSV (`sku_code,farm_id,stock_quantity`).
     *
     * @return array{ok:bool, imported:int, errors:list<string>}
     */
    public function importStocksCsv(string $filePath, ?int $performedBy = null, string $reason = 'Import CSV tồn kho theo trại'): array
    {
        $parsed = $this->readCsvRows($filePath);
        if (! $parsed['ok']) {
            return ['ok' => false, 'imported' => 0, 'errors' => $parsed['errors']];
        }

        $required = ['sku_code', 'farm_id', 'stock_quantity'];
        $missing  = array_diff($required, $parsed['headers']);
        if ($missing !== []) {
            return [
                'ok'       => false,
                'imported' => 0,
                'errors'   => ['File CSV tồn kho thiếu cột bắt buộc: ' . implode(', ', $missing) . '.'],
            ];
        }

        $skuMap = [];
        foreach ($this->db->table('skus')->select('id, sku_code')->get()->getResultArray() as $s) {
            $skuMap[mb_strtoupper($s['sku_code'])] = (int) $s['id'];
        }

        $farmMap = [];
        foreach ($this->db->table('farms')->select('id')->get()->getResultArray() as $f) {
            $farmMap[(int) $f['id']] = true;
        }

        $errors        = [];
        $seenPairs     = [];
        $validatedRows = [];

        foreach ($parsed['rows'] as $entry) {
            $lineNo = $entry['line'];
            $data   = $entry['data'];

            $skuCode = mb_strtoupper(trim((string) ($data['sku_code'] ?? '')));
            $farmRaw = trim((string) ($data['farm_id'] ?? ''));
            $qtyRaw  = trim((string) ($data['stock_quantity'] ?? ''));

            if ($skuCode === '' || $farmRaw === '' || $qtyRaw === '') {
                $errors[] = "Dòng {$lineNo}: Thiếu trường bắt buộc (sku_code, farm_id hoặc stock_quantity).";
                continue;
            }

            if (! isset($skuMap[$skuCode])) {
                $errors[] = "Dòng {$lineNo}: Mã SKU '{$skuCode}' chưa tồn tại trong hệ thống.";
                continue;
            }

            if (! preg_match('/^\d+$/', $farmRaw) || ! isset($farmMap[(int) $farmRaw])) {
                $errors[] = "Dòng {$lineNo}: Mã trại '{$farmRaw}' không tồn tại.";
                continue;
            }

            if (! preg_match('/^-?\d+$/', $qtyRaw)) {
                $errors[] = "Dòng {$lineNo}: Số lượng tồn '{$qtyRaw}' phải là số nguyên.";
                continue;
            }

            $qty    = (int) $qtyRaw;
            $farmId = (int) $farmRaw;
            if ($qty < 0) {
                $errors[] = "Dòng {$lineNo}: Tồn kho không được âm ({$qty}).";
                continue;
            }

            $pairKey = "{$skuCode}|{$farmId}";
            if (isset($seenPairs[$pairKey])) {
                $errors[] = "Dòng {$lineNo}: Trùng cặp SKU '{$skuCode}' và trại #{$farmId} trong file CSV.";
                continue;
            }
            $seenPairs[$pairKey] = $lineNo;

            $validatedRows[] = [
                'sku_id'  => $skuMap[$skuCode],
                'farm_id' => $farmId,
                'qty'     => $qty,
            ];
        }

        if ($errors !== []) {
            return ['ok' => false, 'imported' => 0, 'errors' => $errors];
        }

        $now      = date('Y-m-d H:i:s');
        $batchUid = bin2hex(random_bytes(8));
        $updated  = 0;

        $this->db->transBegin();
        try {
            foreach ($validatedRows as $idx => $item) {
                $existing = $this->db->query(
                    'SELECT stock_quantity FROM farm_stocks WHERE farm_id = ? AND sku_id = ? FOR UPDATE',
                    [$item['farm_id'], $item['sku_id']]
                )->getRowArray();

                $oldQty = is_array($existing) ? (int) $existing['stock_quantity'] : 0;
                $delta  = $item['qty'] - $oldQty;

                if (is_array($existing)) {
                    $this->db->table('farm_stocks')
                        ->where(['farm_id' => $item['farm_id'], 'sku_id' => $item['sku_id']])
                        ->update(['stock_quantity' => $item['qty']]);
                } else {
                    $this->db->table('farm_stocks')->insert([
                        'farm_id'        => $item['farm_id'],
                        'sku_id'         => $item['sku_id'],
                        'stock_quantity' => $item['qty'],
                    ]);
                }

                if ($delta !== 0) {
                    $this->db->table('stock_movements')->insert([
                        'farm_id'             => $item['farm_id'],
                        'sku_id'              => $item['sku_id'],
                        'order_allocation_id' => null,
                        'movement_type'       => StockMovementModel::TYPE_ADJUST,
                        'quantity_delta'      => $delta,
                        'performed_by'        => ($performedBy !== null && $performedBy > 0) ? $performedBy : null,
                        'inspection_note'     => $reason,
                        'idempotency_key'     => "ADJUST:STOCKCSV:{$batchUid}:{$idx}",
                        'created_at'          => $now,
                    ]);
                }

                $updated++;
            }

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Lỗi giao dịch khi cập nhật tồn kho từ CSV.');
            }

            return ['ok' => true, 'imported' => $updated, 'errors' => []];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            return ['ok' => false, 'imported' => 0, 'errors' => [$exception->getMessage()]];
        }
    }

    /**
     * @return array{ok:bool, headers:list<string>, rows:list<array{line:int, data:array<string,string>}>, errors:list<string>}
     */
    private function readCsvRows(string $filePath): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            return ['ok' => false, 'headers' => [], 'rows' => [], 'errors' => ['Không thể đọc tệp CSV đã tải lên.']];
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            return ['ok' => false, 'headers' => [], 'rows' => [], 'errors' => ['Không thể mở tệp CSV.']];
        }

        $rawHeaders = fgetcsv($handle);
        if ($rawHeaders === false || $rawHeaders === [null]) {
            fclose($handle);
            return ['ok' => false, 'headers' => [], 'rows' => [], 'errors' => ['Tệp CSV rỗng hoặc không có dòng tiêu đề.']];
        }

        // Strip UTF-8 BOM if present.
        $rawHeaders[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeaders[0]);
        $headers       = array_map(static fn ($h): string => trim((string) $h), $rawHeaders);

        $rows   = [];
        $lineNo = 1;
        while (($line = fgetcsv($handle)) !== false) {
            $lineNo++;
            if ($line === [null] || count(array_filter($line, static fn ($v): bool => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $idx => $col) {
                $assoc[$col] = isset($line[$idx]) ? (string) $line[$idx] : '';
            }
            $rows[] = ['line' => $lineNo, 'data' => $assoc];
        }

        fclose($handle);

        if ($rows === []) {
            return ['ok' => false, 'headers' => $headers, 'rows' => [], 'errors' => ['Tệp CSV không có dòng dữ liệu nào.']];
        }

        return ['ok' => true, 'headers' => $headers, 'rows' => $rows, 'errors' => []];
    }
}
