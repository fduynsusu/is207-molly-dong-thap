<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\CatalogCsvImportService;
use App\Models\CategoryModel;
use App\Models\ProductImageModel;
use App\Models\ProductModel;
use App\Models\SkuModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

/**
 * Global Admin (SUPER_ADMIN) controller for managing categories, products,
 * product images, SKUs, and bulk CSV imports.
 */
class AdminCatalogController extends BaseController
{
    private const ALLOWED_IMAGE_MIME = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private const ALLOWED_IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp'];
    private const MAX_IMAGE_BYTES   = 2097152; // 2 MB

    public function index(): string
    {
        $db         = Database::connect();
        $categoryId = (int) ($this->request->getGet('category_id') ?? 0);
        $keyword    = trim((string) ($this->request->getGet('q') ?? ''));

        $categories = $db->table('categories')->orderBy('id', 'ASC')->get()->getResultArray();

        $productBuilder = $db->table('products p')
            ->select('p.*, c.name AS category_name')
            ->join('categories c', 'c.id = p.category_id', 'left')
            ->orderBy('p.id', 'DESC');

        if ($categoryId > 0) {
            $productBuilder->where('p.category_id', $categoryId);
        }
        if ($keyword !== '') {
            $productBuilder->groupStart()
                ->like('p.name', $keyword)
                ->orLike('p.description', $keyword)
                ->groupEnd();
        }

        $products = $productBuilder->get()->getResultArray();

        $imagesByProduct = [];
        foreach ($db->table('product_images')->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray() as $img) {
            $imagesByProduct[(int) $img['product_id']][] = $img;
        }

        $skusByProduct = [];
        $skuRows       = $db->table('skus s')
            ->select('s.*, bp.unit_price AS b2b_unit_price')
            ->join('b2b_prices bp', 'bp.sku_id = s.id', 'left')
            ->orderBy('s.id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($skuRows as $sku) {
            $skusByProduct[(int) $sku['product_id']][] = $sku;
        }

        return view('admin/catalog/index', [
            'user'            => (new AuthService())->currentUser(),
            'categories'      => $categories,
            'products'        => $products,
            'imagesByProduct' => $imagesByProduct,
            'skusByProduct'   => $skusByProduct,
            'selectedCatId'   => $categoryId,
            'keyword'         => $keyword,
        ]);
    }

    public function storeCategory(): RedirectResponse
    {
        $name = trim((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->with('error', 'Tên danh mục không được để trống.');
        }

        $model = new CategoryModel();
        if ($model->where('name', $name)->first() !== null) {
            return redirect()->back()->with('error', 'Danh mục "' . $name . '" đã tồn tại.');
        }

        $model->insert(['name' => mb_substr($name, 0, 100)]);

        return redirect()->to('/admin/catalog')->with('success', 'Đã thêm danh mục "' . $name . '".');
    }

    public function updateCategory(int $id): RedirectResponse
    {
        $name  = trim((string) $this->request->getPost('name'));
        $model = new CategoryModel();

        if ($model->find($id) === null) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy danh mục.');
        }
        if ($name === '') {
            return redirect()->back()->with('error', 'Tên danh mục không được để trống.');
        }

        $duplicate = $model->where('name', $name)->where('id !=', $id)->first();
        if ($duplicate !== null) {
            return redirect()->back()->with('error', 'Tên danh mục "' . $name . '" đã được sử dụng.');
        }

        $model->update($id, ['name' => mb_substr($name, 0, 100)]);

        return redirect()->to('/admin/catalog')->with('success', 'Đã cập nhật danh mục.');
    }

    public function storeProduct(): RedirectResponse
    {
        $categoryId  = (int) $this->request->getPost('category_id');
        $name        = trim((string) $this->request->getPost('name'));
        $description = trim((string) $this->request->getPost('description'));

        if ($name === '' || $categoryId <= 0 || (new CategoryModel())->find($categoryId) === null) {
            return redirect()->back()->withInput()->with('error', 'Vui lòng chọn danh mục hợp lệ và nhập tên sản phẩm.');
        }

        (new ProductModel())->insert([
            'category_id' => $categoryId,
            'name'        => mb_substr($name, 0, 180),
            'description' => $description !== '' ? $description : null,
            'is_active'   => 1,
        ]);

        return redirect()->to('/admin/catalog')->with('success', 'Đã thêm sản phẩm "' . $name . '".');
    }

    public function updateProduct(int $id): RedirectResponse
    {
        $model = new ProductModel();
        if ($model->find($id) === null) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy sản phẩm.');
        }

        $categoryId  = (int) $this->request->getPost('category_id');
        $name        = trim((string) $this->request->getPost('name'));
        $description = trim((string) $this->request->getPost('description'));

        if ($name === '' || $categoryId <= 0 || (new CategoryModel())->find($categoryId) === null) {
            return redirect()->back()->with('error', 'Danh mục hoặc tên sản phẩm không hợp lệ.');
        }

        $model->update($id, [
            'category_id' => $categoryId,
            'name'        => mb_substr($name, 0, 180),
            'description' => $description !== '' ? $description : null,
        ]);

        return redirect()->to('/admin/catalog')->with('success', 'Đã cập nhật sản phẩm.');
    }

    public function toggleProduct(int $id): RedirectResponse
    {
        $model   = new ProductModel();
        $product = $model->find($id);
        if (! is_array($product)) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy sản phẩm.');
        }

        $nextState = ((int) $product['is_active'] === 1) ? 0 : 1;
        $model->update($id, ['is_active' => $nextState]);

        $label = $nextState === 1 ? 'hiển thị lại' : 'ẩn/ngừng bán';

        return redirect()->to('/admin/catalog')->with('success', "Đã {$label} sản phẩm \"{$product['name']}\".");
    }

    public function uploadImage(int $productId): RedirectResponse
    {
        $product = (new ProductModel())->find($productId);
        if (! is_array($product)) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy sản phẩm.');
        }

        $file = $this->request->getFile('image');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->back()->with('error', 'Tệp ảnh tải lên không hợp lệ.');
        }

        if ($file->getSize() > self::MAX_IMAGE_BYTES) {
            return redirect()->back()->with('error', 'Kích thước ảnh tối đa 2MB.');
        }

        $ext  = mb_strtolower((string) $file->getClientExtension());
        $mime = mb_strtolower((string) $file->getMimeType());
        if (! in_array($ext, self::ALLOWED_IMAGE_EXT, true) || ! in_array($mime, self::ALLOWED_IMAGE_MIME, true)) {
            return redirect()->back()->with('error', 'Chỉ chấp nhận tệp ảnh JPG, PNG hoặc WEBP.');
        }

        $targetDir = FCPATH . 'uploads/products';
        if (! is_dir($targetDir) && ! mkdir($targetDir, 0775, true) && ! is_dir($targetDir)) {
            return redirect()->back()->with('error', 'Không thể tạo thư mục lưu ảnh.');
        }

        $newName = sprintf('prod_%d_%s.%s', $productId, bin2hex(random_bytes(6)), $ext);
        $file->move($targetDir, $newName);

        $sortOrder = (int) ($this->request->getPost('sort_order') ?? 0);
        (new ProductImageModel())->insert([
            'product_id' => $productId,
            'image_url'  => '/uploads/products/' . $newName,
            'sort_order' => max(0, $sortOrder),
        ]);

        return redirect()->to('/admin/catalog')->with('success', 'Đã tải ảnh lên cho "' . $product['name'] . '".');
    }

    public function deleteImage(int $imageId): RedirectResponse
    {
        $model = new ProductImageModel();
        $image = $model->find($imageId);
        if (! is_array($image)) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy ảnh.');
        }

        $url = (string) $image['image_url'];
        if (str_starts_with($url, '/uploads/products/')) {
            $diskPath = FCPATH . ltrim($url, '/');
            if (is_file($diskPath)) {
                @unlink($diskPath);
            }
        }

        $model->delete($imageId);

        return redirect()->to('/admin/catalog')->with('success', 'Đã xóa ảnh sản phẩm.');
    }

    public function storeSku(int $productId): RedirectResponse
    {
        $product = (new ProductModel())->find($productId);
        if (! is_array($product)) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy sản phẩm.');
        }

        $skuCode   = mb_strtoupper(trim((string) $this->request->getPost('sku_code')));
        $saleUnit  = mb_strtolower(trim((string) $this->request->getPost('sale_unit')));
        $grade     = trim((string) $this->request->getPost('grade'));
        $priceRaw  = trim((string) $this->request->getPost('unit_price'));
        $b2bRaw    = trim((string) $this->request->getPost('b2b_price'));

        if ($skuCode === '' || ! in_array($saleUnit, SkuModel::VALID_UNITS, true) || ! is_numeric($priceRaw) || (float) $priceRaw <= 0) {
            return redirect()->back()->with('error', 'Thông tin SKU không hợp lệ (mã SKU, quy cách con/cap/bo, giá > 0).');
        }

        if ($b2bRaw !== '' && (! is_numeric($b2bRaw) || (float) $b2bRaw <= 0)) {
            return redirect()->back()->with('error', 'Giá sỉ B2B phải là số dương.');
        }

        $skuModel = new SkuModel();
        if ($skuModel->where('sku_code', $skuCode)->first() !== null) {
            return redirect()->back()->with('error', 'Mã SKU "' . $skuCode . '" đã tồn tại.');
        }

        $skuId = (int) $skuModel->insert([
            'product_id' => $productId,
            'sku_code'   => mb_substr($skuCode, 0, 60),
            'sale_unit'  => $saleUnit,
            'grade'      => $grade !== '' ? mb_substr($grade, 0, 80) : null,
            'unit_price' => number_format((float) $priceRaw, 2, '.', ''),
            'is_active'  => 1,
        ], true);

        if ($b2bRaw !== '') {
            Database::connect()->table('b2b_prices')->insert([
                'sku_id'     => $skuId,
                'unit_price' => number_format((float) $b2bRaw, 2, '.', ''),
            ]);
        }

        return redirect()->to('/admin/catalog')->with('success', 'Đã thêm SKU "' . $skuCode . '".');
    }

    public function updateSku(int $skuId): RedirectResponse
    {
        $skuModel = new SkuModel();
        $sku      = $skuModel->find($skuId);
        if (! is_array($sku)) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy SKU.');
        }

        $saleUnit = mb_strtolower(trim((string) $this->request->getPost('sale_unit')));
        $grade    = trim((string) $this->request->getPost('grade'));
        $priceRaw = trim((string) $this->request->getPost('unit_price'));
        $b2bRaw   = trim((string) $this->request->getPost('b2b_price'));

        if (! in_array($saleUnit, SkuModel::VALID_UNITS, true) || ! is_numeric($priceRaw) || (float) $priceRaw <= 0) {
            return redirect()->back()->with('error', 'Quy cách hoặc giá bán lẻ không hợp lệ.');
        }

        if ($b2bRaw !== '' && (! is_numeric($b2bRaw) || (float) $b2bRaw <= 0)) {
            return redirect()->back()->with('error', 'Giá sỉ B2B phải là số dương.');
        }

        $skuModel->update($skuId, [
            'sale_unit'  => $saleUnit,
            'grade'      => $grade !== '' ? mb_substr($grade, 0, 80) : null,
            'unit_price' => number_format((float) $priceRaw, 2, '.', ''),
        ]);

        $db          = Database::connect();
        $existingB2b = $db->table('b2b_prices')->where('sku_id', $skuId)->get()->getRowArray();
        if ($b2bRaw === '') {
            if (is_array($existingB2b)) {
                $db->table('b2b_prices')->where('sku_id', $skuId)->delete();
            }
        } else {
            $formattedB2b = number_format((float) $b2bRaw, 2, '.', '');
            if (is_array($existingB2b)) {
                $db->table('b2b_prices')->where('sku_id', $skuId)->update(['unit_price' => $formattedB2b]);
            } else {
                $db->table('b2b_prices')->insert(['sku_id' => $skuId, 'unit_price' => $formattedB2b]);
            }
        }

        return redirect()->to('/admin/catalog')->with('success', 'Đã cập nhật SKU "' . $sku['sku_code'] . '".');
    }

    public function toggleSku(int $skuId): RedirectResponse
    {
        $skuModel = new SkuModel();
        $sku      = $skuModel->find($skuId);
        if (! is_array($sku)) {
            return redirect()->to('/admin/catalog')->with('error', 'Không tìm thấy SKU.');
        }

        $nextState = ((int) $sku['is_active'] === 1) ? 0 : 1;
        $skuModel->update($skuId, ['is_active' => $nextState]);

        $label = $nextState === 1 ? 'bật bán lại' : 'ẩn/ngừng bán';

        return redirect()->to('/admin/catalog')->with('success', "Đã {$label} SKU \"{$sku['sku_code']}\".");
    }

    public function importForm(): string
    {
        return view('admin/catalog/import', [
            'user' => (new AuthService())->currentUser(),
        ]);
    }

    public function importCatalog(): RedirectResponse
    {
        return $this->handleCsvUpload('catalog_csv', 'catalog');
    }

    public function importStocks(): RedirectResponse
    {
        return $this->handleCsvUpload('stocks_csv', 'stocks');
    }

    public function downloadSampleCatalogCsv(): ResponseInterface
    {
        $path = ROOTPATH . 'database/samples/catalog_import_sample.csv';
        if (! is_file($path)) {
            return $this->response->setStatusCode(404)->setBody('Sample file not found.');
        }

        return $this->response->download($path, null)->setFileName('catalog_import_sample.csv');
    }

    public function downloadSampleStocksCsv(): ResponseInterface
    {
        $path = ROOTPATH . 'database/samples/stocks.csv';
        if (! is_file($path)) {
            return $this->response->setStatusCode(404)->setBody('Sample file not found.');
        }

        return $this->response->download($path, null)->setFileName('stocks.csv');
    }

    private function handleCsvUpload(string $fieldName, string $mode): RedirectResponse
    {
        $file = $this->request->getFile($fieldName);
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->back()->with('error', 'Vui lòng chọn tệp CSV hợp lệ.');
        }

        $ext = mb_strtolower((string) $file->getClientExtension());
        if ($ext !== 'csv') {
            return redirect()->back()->with('error', 'Chỉ chấp nhận tệp định dạng .csv.');
        }

        $user        = (new AuthService())->currentUser();
        $performedBy = (int) ($user['id'] ?? 0);
        $service     = new CatalogCsvImportService();

        $result = $mode === 'catalog'
            ? $service->importCatalogCsv($file->getTempName(), $performedBy)
            : $service->importStocksCsv($file->getTempName(), $performedBy);

        if (! $result['ok']) {
            return redirect()->back()->with('import_errors', $result['errors']);
        }

        $label = $mode === 'catalog' ? 'SKU hàng hóa' : 'bản ghi tồn kho';

        return redirect()->to('/admin/catalog/import')->with(
            'success',
            "Import thành công {$result['imported']} {$label}."
        );
    }
}
