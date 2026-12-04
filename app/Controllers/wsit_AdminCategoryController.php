<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_Category;

class wsit_AdminCategoryController extends wsit_Controller
{
    private wsit_Category $categoryModel;

    protected function before(): void
    {
        $this->requireAdmin();
    }

    public function __construct()
    {
        parent::__construct();
        $this->categoryModel = new wsit_Category();
    }

    public function index(): string
    {
        $categories = $this->categoryModel->all();
        foreach ($categories as &$category) {
            $category['product_count'] = $this->categoryModel->countProducts((int)$category['id']);
        }
        unset($category);
        return $this->view('admin/categories/wsit_index', [
            'pageTitle' => trans('admin_categories') . ' | ' . trans('admin'),
            'categories'=> $categories,
        ], 'wsit_admin_material');
    }

    public function create(): string
    {
        return $this->view('admin/categories/wsit_form', [
            'pageTitle' => trans('admin_add_category') . ' | ' . trans('admin'),
            'category'  => null,
        ], 'wsit_admin_material');
    }

    public function edit(int $id): string
    {
        $category = $this->categoryModel->find($id);
        if ($category === null) {
            $this->redirect('/mf-dashboard/categories');
        }
        return $this->view('admin/categories/wsit_form', [
            'pageTitle' => trans('admin_edit_category') . ' | ' . trans('admin'),
            'category'  => $category,
        ], 'wsit_admin_material');
    }

    public function duplicate(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/categories');
        }

        $category = $this->categoryModel->find($id);
        if ($category === null) {
            $this->flash('error', trans('admin_not_found'));
            $this->redirect('/mf-dashboard/categories');
        }

        $data = $category;
        unset($data['id'], $data['created_at']);
        $data['name_en']    = trim((string)$category['name_en']) . ' (Copy)';
        $data['name_bn']    = trim((string)($category['name_bn'] ?? '')) !== ''
            ? $category['name_bn'] . ' (কপি)'
            : $category['name_bn'];
        $data['slug']       = $this->uniqueSlug(slugify($data['name_en']), null);
        $data['active']     = 0;
        $data['hide_price'] = (int)($category['hide_price'] ?? 0);
        $data['sort_order'] = 0;

        $this->categoryModel->create($data);
        $this->flash('success', trans('admin_category_saved'));
        $this->redirect('/mf-dashboard/categories');
    }

    public function store(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/categories');
        }
        $data = $this->collectData($request);
        $data['slug'] = $this->uniqueSlug($data['slug']);
        $image = $this->handleUpload($request);
        if ($image !== null) {
            $data['image'] = $image;
        }
        $this->categoryModel->create($data);
        $this->flash('success', trans('admin_category_saved'));
        $this->redirect('/mf-dashboard/categories');
    }

    public function update(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/categories/' . $id . '/edit');
        }
        $data = $this->collectData($request);
        $data['slug'] = $this->uniqueSlug($data['slug'], $id);
        $image = $this->handleUpload($request);
        if ($image !== null) {
            $data['image'] = $image;
        } elseif ($request->input('remove_image') === '1') {
            // Cleared on purpose: the card falls back to the category icon.
            $data['image'] = null;
        }
        $this->categoryModel->update($id, $data);
        $this->flash('success', trans('admin_category_saved'));
        $this->redirect('/mf-dashboard/categories/' . $id . '/edit');
    }

    public function destroy(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/categories');
        }
        $this->categoryModel->delete($id);
        $this->flash('success', trans('admin_deleted'));
        $this->redirect('/mf-dashboard/categories');
    }

    public function toggle(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/categories');
        }
        $category = $this->categoryModel->find($id);
        if ($category) {
            $this->categoryModel->update($id, ['active' => (int)$category['active'] === 1 ? 0 : 1]);
        }
        $this->redirect('/mf-dashboard/categories');
    }

    public function reorder(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/categories');
        }
        $order = $request->input('order', []);
        if (is_array($order)) {
            foreach ($order as $id => $value) {
                $id = (int)$id;
                if ($id <= 0) {
                    continue;
                }
                $this->categoryModel->update($id, ['sort_order' => (int)$value]);
            }
        }
        $this->flash('success', trans('admin_category_saved'));
        $this->redirect('/mf-dashboard/categories');
    }

    private function collectData(wsit_Request $request): array
    {
        $active = $request->input('active');
        return [
            'slug'           => slugify($request->input('slug', $request->input('name_en'))),
            'name_en'        => $request->input('name_en'),
            'name_bn'        => $request->input('name_bn', $request->input('name_en')),
            'description_en' => $request->input('description_en'),
            'description_bn' => $request->input('description_bn'),
            'active'         => $active === '1' ? 1 : 0,
            'hide_price'     => $request->input('hide_price') === '1' ? 1 : 0,
            'sort_order'     => (int)$request->input('sort_order', 0),
        ];
    }

    private function uniqueSlug(string $slug, int|null $ignoreId = null): string
    {
        $base = $slug;
        $i = 1;
        while ($this->categoryModel->slugExists($slug, $ignoreId)) {
            $slug = $base . '-' . ($i++);
        }
        return $slug;
    }

    private function handleUpload(wsit_Request $request): ?string
    {
        $file = $request->file('image');
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || (int)($file['size'] ?? 0) > 4 * 1024 * 1024) {
            return null;
        }
        // Sniff the bytes, never the client-supplied MIME type.
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $type  = $finfo->file($tmpName) ?: '';
        if (!isset($allowed[$type])) {
            return null;
        }

        $name = 'cat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$type];
        $target = public_path('assets/img/' . $name);
        if (!move_uploaded_file($file['tmp_name'], $target)) {
            return null;
        }
        // Apply watermark immediately, same as product uploads.
        image_watermark_apply('assets/img/' . $name);
        return 'assets/img/' . $name;
    }
}