<?php
declare(strict_types=1);

/** Admin: write, publish and remove travel guides. */
final class GuideAdminController
{
    private function seo(string $title): array
    {
        return ['title' => $title . ' | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'];
    }

    public function index(): void
    {
        Auth::requirePermission('seo.manage');
        view('admin/guides', ['seo' => $this->seo('Guides'), 'guides' => GuideService::make()->all()]);
    }

    public function form(?int $id = null): void
    {
        Auth::requirePermission('seo.manage');
        $guide = $id ? GuideService::make()->find($id) : null;
        if ($id && !$guide) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }
        $old = $_SESSION['old_guide'] ?? null;
        unset($_SESSION['old_guide']);
        if ($old) $guide = array_merge($guide ?? [], $old, ['related_car_ids' => implode(',', (array) ($old['related_car_ids'] ?? []))]);
        view('admin/guide-form', [
            'seo' => $this->seo(($id ? 'Edit' : 'New') . ' Guide'),
            'guide' => $guide,
            'id' => $id,
            'cars' => array_values(array_filter(CarService::make()->all(), static fn($c) => !in_array($c['status'], ['retired', 'draft'], true))),
        ]);
    }

    public function save(): void
    {
        Auth::requirePermission('seo.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/guides');
        }
        $service = GuideService::make();
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $existing = $id ? $service->find($id) : null;
        if ($id && !$existing) {
            flash('error', 'Guide not found.');
            redirect('admin/guides');
        }
        $back = $id ? 'admin/guides/' . $id . '/edit' : 'admin/guides/new';

        [$data, $errors] = $service->clean($_POST, $existing);
        $images = ImageService::make();
        $uploadError = null;
        $cover = $images->storeUpload($_FILES['cover_image'] ?? [], '/assets/images/guides', 'guide', $uploadError);
        if ($uploadError) $errors[] = $uploadError;
        if ($errors) {
            if ($cover) $images->delete($cover);
            $_SESSION['old_guide'] = $_POST;
            flash('error', implode(' ', $errors));
            redirect($back);
        }
        if ($cover) {
            $data['cover_image'] = $cover;
        } elseif (!empty($_POST['remove_cover'])) {
            $data['cover_image'] = null;
        }
        $savedId = $service->save($data, $id);
        if ($existing && array_key_exists('cover_image', $data) && $existing['cover_image'] && $existing['cover_image'] !== $data['cover_image']) {
            $images->delete($existing['cover_image']);
        }
        AuditService::make()->log($id ? 'guide.updated' : 'guide.created', 'Guide "' . $data['title'] . '" saved as ' . $data['status'] . '.', null, 'guide', $savedId);
        flash('success', $data['status'] === 'published'
            ? 'Guide saved and ' . (strtotime((string) $data['published_at']) > time() ? 'scheduled for ' . date('d M Y, H:i', strtotime((string) $data['published_at'])) : 'published') . '.'
            : 'Draft saved. Use Preview to check it before publishing.');
        redirect('admin/guides/' . $savedId . '/edit');
    }

    public function delete(int $id): void
    {
        Auth::requirePermission('seo.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/guides');
        }
        $service = GuideService::make();
        if ($guide = $service->find($id)) {
            $service->delete($id);
            ImageService::make()->delete($guide['cover_image']);
            AuditService::make()->log('guide.deleted', 'Guide "' . $guide['title'] . '" deleted.', null, 'guide', $id);
            flash('success', 'Guide deleted.');
        }
        redirect('admin/guides');
    }
}
