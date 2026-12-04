<?php
declare(strict_types=1);

/** Admin: create, edit and remove promo codes. */
final class PromoCodeAdminController
{
    private function seo(string $title): array
    {
        return ['title' => $title . ' | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'];
    }

    public function index(): void
    {
        Auth::requirePermission('settings.manage');
        view('admin/promo-codes', [
            'seo' => $this->seo('Promo Codes'),
            'codes' => PromoCodeService::make()->all(),
        ]);
    }

    public function form(?int $id = null): void
    {
        Auth::requirePermission('settings.manage');
        $code = $id ? PromoCodeService::make()->find($id) : null;
        if ($id && !$code) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }
        $old = $_SESSION['old_promo'] ?? null;
        unset($_SESSION['old_promo']);
        view('admin/promo-code-form', [
            'seo' => $this->seo(($id ? 'Edit' : 'Add') . ' Promo Code'),
            'code' => $old ?? $code,
            'id' => $id,
        ]);
    }

    public function save(): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/promo-codes');
        }
        $service = PromoCodeService::make();
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        if ($id && !$service->find($id)) {
            flash('error', 'Promo code not found.');
            redirect('admin/promo-codes');
        }
        [$data, $errors] = $service->clean($_POST, $id);
        if ($errors) {
            $_SESSION['old_promo'] = $_POST;
            flash('error', implode(' ', $errors));
            redirect($id ? 'admin/promo-codes/' . $id . '/edit' : 'admin/promo-codes/new');
        }
        $savedId = $service->save($data, $id);
        AuditService::make()->log($id ? 'promo.updated' : 'promo.created', 'Promo code ' . $data['code'] . ($id ? ' updated.' : ' created.'), null, 'promo_code', $savedId);
        flash('success', 'Promo code ' . $data['code'] . ' saved.');
        redirect('admin/promo-codes');
    }

    public function delete(int $id): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/promo-codes');
        }
        $service = PromoCodeService::make();
        $code = $service->find($id);
        if ($code) {
            $service->delete($id);
            AuditService::make()->log('promo.deleted', 'Promo code ' . $code['code'] . ' deleted.', null, 'promo_code', $id);
            flash('success', 'Promo code ' . $code['code'] . ' deleted. Bookings that used it keep their discount.');
        }
        redirect('admin/promo-codes');
    }
}
