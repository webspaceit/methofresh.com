<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_Category;
use App\Models\wsit_Product;
use App\Models\wsit_ProductVariant;

class wsit_AdminProductController extends wsit_Controller
{
    private wsit_Product $productModel;
    private wsit_Category $categoryModel;
    private wsit_ProductVariant $variantModel;

    protected function before(): void
    {
        $this->requireAdmin();
    }

    public function __construct()
    {
        parent::__construct();
        $this->productModel = new wsit_Product();
        $this->categoryModel = new wsit_Category();
        $this->variantModel = new wsit_ProductVariant();
    }

    public function index(wsit_Request $request): string
    {
        // Heal products that predate the search key (schema seeds, legacy
        // repair scripts) so romanized search works right after install.
        foreach ($this->productModel->staleSearchKeys() as $stale) {
            $this->productModel->update((int)$stale['id'], [
                'search_key' => product_search_key($stale),
            ]);
        }

        $search      = trim((string)$request->query('q', ''));
        $categoryId  = (int)$request->query('category', 0);
        $filters     = $this->filtersFrom($request);
        $products    = $this->productModel->search($search, $categoryId, $filters);
        $categories  = $this->categoryModel->localized($this->categoryModel->all(), app_locale());

        return $this->view('admin/products/wsit_index', [
            'pageTitle'  => trans('admin_products') . ' | ' . trans('admin'),
            'products'   => $products,
            'search'     => $search,
            'categoryId' => $categoryId,
            'filters'    => $filters,
            'categories' => $categories,
        ], 'wsit_admin_material');
    }

    /**
     * Only the whitelisted values reach the model, so a crafted query
     * string can never alter the SQL.
     */
    private function filtersFrom(wsit_Request $request): array
    {
        $status = (string)$request->query('status', '');
        $stock  = (string)$request->query('stock', '');
        $flag   = (string)$request->query('flag', '');
        $sort   = (string)$request->query('sort', 'newest');

        return [
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
            'stock'  => in_array($stock, ['in', 'out', 'low'], true) ? $stock : '',
            'flag'   => in_array($flag, ['featured', 'new', 'sale'], true) ? $flag : '',
            'sort'   => in_array($sort, ['newest', 'oldest', 'price_asc', 'price_desc', 'popular', 'name_asc', 'stock_low'], true) ? $sort : 'newest',
        ];
    }

    public function searchJson(wsit_Request $request): void
    {
        $search     = trim((string)$request->query('q', ''));
        $categoryId = (int)$request->query('category', 0);
        $products   = $this->productModel->search($search, $categoryId, $this->filtersFrom($request));
        $html = $this->render('admin/products/wsit__rows', ['products' => $products]);

        $this->json([
            'count'       => count($products),
            'count_label' => format_number(count($products)) . ' ' . trans('admin_products_count'),
            'html'        => $html,
        ]);
    }

    /**
     * Stamps the logo onto a small batch of product photos and reports what is
     * left. The dashboard calls this repeatedly (shared hosting has no shell
     * access, so the backfill has to run over HTTP in small chunks).
     */
    public function watermarkBatch(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->json(['ok' => false, 'message' => trans('validate_token')], 419);
            return;
        }

        $batch   = max(1, min(20, (int)$request->input('batch', 6)));
        $paths   = image_watermark_pending($batch);
        $stamped = 0;
        $failed  = 0;
        foreach ($paths as $rel) {
            if (image_watermark_apply($rel)) {
                $stamped++;
            } else {
                $failed++;
            }
        }

        $remaining = count(image_watermark_pending());

        $this->json([
            'ok'        => true,
            'stamped'   => $stamped,
            'failed'    => $failed,
            'remaining' => $remaining,
            'total'     => count(product_image_paths()),
            'done'      => $remaining === 0,
        ]);
    }

    /**
     * Read-only health check for the watermark pipeline (logged-in admins
     * only): says whether GD, the logo and a writable image folder are all in
     * place, plus how many photos still need a stamp.
     */
    public function watermarkStatus(): void
    {
        $root = public_path('assets/img');
        $dir  = $root . '/wm';

        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $writable = is_dir($dir) && is_writable($dir);
        $probeOk  = false;
        if ($writable) {
            $probe   = $dir . '/.write-test';
            $probeOk = @file_put_contents($probe, 'ok') !== false;
            @unlink($probe);
        }

        $logo = image_watermark_logo_file();

        $this->json([
            'ok'               => true,
            'gd'               => function_exists('imagecreatefromjpeg') && function_exists('imagecreatetruecolor'),
            'webp'             => function_exists('imagecreatefromwebp'),
            'logo'             => $logo,
            'logo_readable'    => $logo !== null && is_readable($logo),
            'img_dir'          => $root,
            'img_dir_writable' => is_dir($root) && is_writable($root),
            'wm_dir_writable'  => $probeOk,
            'total'            => count(product_image_paths()),
            'pending'          => count(image_watermark_pending()),
            'sample'           => image_watermark_pending(1)[0] ?? null,
        ]);
    }

    public function create(): string
    {
        $categories = $this->categoryModel->localized($this->categoryModel->all(), app_locale());
        return $this->view('admin/products/wsit_form', [
            'pageTitle' => trans('admin_add_product') . ' | ' . trans('admin'),
            'product'   => null,
            'categories'=> $categories,
            'variants'  => [],
            'productImages' => [],
        ], 'wsit_admin_material');
    }

    public function edit(int $id): string
    {
        $product = $this->productModel->find($id);
        if ($product === null) {
            $this->flash('error', trans('admin_saved') === '' ? 'Not found' : 'Product not found');
            $this->redirect('/mf-dashboard/products');
        }
        $categories = $this->categoryModel->localized($this->categoryModel->all(), app_locale());
        return $this->view('admin/products/wsit_form', [
            'pageTitle' => trans('admin_edit_product') . ' | ' . trans('admin'),
            'product'   => $product,
            'categories'=> $categories,
            'variants'  => $this->variantModel->forProduct($id, false),
            'productImages' => $this->productModel->imagesForProduct($id),
        ], 'wsit_admin_material');
    }

    public function duplicate(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/products');
        }

        $product = $this->productModel->find($id);
        if ($product === null) {
            $this->flash('error', trans('admin_not_found'));
            $this->redirect('/mf-dashboard/products');
        }

        $data = $product;
        unset($data['id'], $data['created_at']);
        $data['name_en']     = trim((string)$product['name_en']) . ' (Copy)';
        $data['name_bn']     = trim((string)($product['name_bn'] ?? '')) !== ''
            ? $product['name_bn'] . ' (কপি)'
            : $product['name_bn'];
        $data['slug']        = $product['slug'] . '-copy-' . time();
        $data['sku']         = $product['sku'] . '-COPY';
        $data['stock']       = 0;
        $data['sold']        = 0;
        $data['active']      = 0;
        $data['featured']    = 0;
        $data['new_arrival'] = 0;

        $copyId = $this->productModel->create($data);
        if ($copyId > 0) {
            $this->variantModel->copyTo($id, $copyId);
        }
        $this->flash('success', trans('admin_product_saved'));
        $this->redirect('/mf-dashboard/products');
    }

    public function store(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/products');
        }

        $data = $this->collectData($request);
        $data['slug'] = $this->uniqueSlug($data['slug']);

        $primaryImage = $this->handleUpload($request);
        $images = $this->handleUploads($request);
        if ($primaryImage !== null) {
            $data['image'] = $primaryImage;
        } elseif ($images) {
            $data['image'] = array_shift($images);
        }

        $newId = $this->productModel->create($data);
        $this->productModel->addImages($newId, $images);
        $this->variantModel->sync($newId, $request->inputArray('variants'));
        $this->flash('success', trans('admin_product_saved'));
        $this->redirect('/mf-dashboard/products');
    }

    public function update(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/products/' . $id . '/edit');
        }

        $data = $this->collectData($request);
        $data['slug'] = $this->uniqueSlug($data['slug'], $id);

        $primaryImage = $this->handleUpload($request);
        $images = $this->handleUploads($request);
        if ($primaryImage !== null) {
            $data['image'] = $primaryImage;
        }

        $this->productModel->update($id, $data);
        $this->productModel->addImages($id, $images);
        $this->variantModel->sync($id, $request->inputArray('variants'));
        $this->flash('success', trans('admin_product_saved'));
        $this->redirect('/mf-dashboard/products/' . $id . '/edit');
    }

    public function destroy(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/products');
        }
        $this->productModel->delete($id);
        $this->flash('success', trans('admin_deleted'));
        $this->redirect('/mf-dashboard/products');
    }

    public function toggle(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/products');
        }
        $product = $this->productModel->find($id);
        if ($product) {
            $this->productModel->update($id, [
                'active'   => (int)$product['active'] === 1 ? 0 : 1,
                'featured' => (int)$product['featured'],
            ]);
        }
        $this->redirect('/mf-dashboard/products');
    }

    public function toggleFeatured(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/products');
        }
        $product = $this->productModel->find($id);
        if ($product) {
            $this->productModel->update($id, [
                'featured' => (int)$product['featured'] === 1 ? 0 : 1,
                'active'   => (int)$product['active'],
            ]);
        }
        $this->redirect('/mf-dashboard/products');
    }

    public function toggleNewArrival(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/products');
        }
        $product = $this->productModel->find($id);
        if ($product) {
            $this->productModel->update($id, [
                'new_arrival' => (int)$product['new_arrival'] === 1 ? 0 : 1,
                'active'      => (int)$product['active'],
            ]);
        }
        $this->redirect('/mf-dashboard/products');
    }

    private function collectData(wsit_Request $request): array
    {
        $active = $request->input('active');
        $featured = $request->input('featured');
        $salePrice = $request->input('sale_price');

        return [
            'category_id'     => (int)$request->input('category_id'),
            'slug'            => slugify($request->input('slug', $request->input('name_en'))),
            'sku'             => $request->input('sku'),
            'name_en'         => $request->input('name_en'),
            'name_bn'         => $request->input('name_bn', $request->input('name_en')),
            'description_en'  => $request->input('description_en'),
            'description_bn'  => $request->input('description_bn'),
            'seo_description' => trim((string)$request->input('seo_description', '')) ?: null,
            'seo_og_image'    => trim((string)$request->input('seo_og_image', '')) ?: null,
            'price'           => (float)$request->input('price', 0),
            'sale_price'      => $salePrice !== '' && (float)$salePrice > 0 ? (float)$salePrice : null,
            'stock'           => (int)$request->input('stock', 0),
            'weight'          => max(0.0, (float)$request->input('weight', 0)),
            'gallery_interval' => in_array((int)$request->input('gallery_interval', 5), [2, 3, 5, 8, 10], true)
                ? (int)$request->input('gallery_interval', 5) : 5,
            'gallery_effect'  => in_array($request->input('gallery_effect', 'slide'), ['slide', 'fade'], true)
                ? $request->input('gallery_effect', 'slide') : 'slide',
            'active'          => $active === '1' ? 1 : 0,
            'featured'        => $featured === '1' ? 1 : 0,
        ];
    }

    private function uniqueSlug(string $slug, int|null $ignoreId = null): string
    {
        $base = $slug;
        $i = 1;
        while ($this->productModel->slugExists($slug, $ignoreId)) {
            $slug = $base . '-' . ($i++);
        }
        return $slug;
    }

    private function storeImage(string $tmpName): ?string
    {
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $type = $finfo->file($tmpName) ?: '';
        if (!isset($allowed[$type])) {
            return null;
        }
        $name = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$type];
        if (!move_uploaded_file($tmpName, public_path('assets/img/' . $name))) {
            return null;
        }
        $path = 'assets/img/' . $name;
        image_watermark_apply($path);
        return $path;
    }

    private function handleUpload(wsit_Request $request): ?string
    {
        $file = $request->file('image');
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }
        return $this->storeImage((string)($file['tmp_name'] ?? ''));
    }

    private function handleUploads(wsit_Request $request): array
    {
        $files = $request->file('images');
        if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
            return [];
        }

        $saved = [];
        foreach ($files['name'] as $index => $_originalName) {
            if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $tmpName = (string)($files['tmp_name'][$index] ?? '');
            $path = $this->storeImage($tmpName);
            if ($path !== null) {
                $saved[] = $path;
            }
        }
        return $saved;
    }
}
