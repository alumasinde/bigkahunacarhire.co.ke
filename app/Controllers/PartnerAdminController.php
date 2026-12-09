<?php
declare(strict_types=1);

/** Admin: partner car owners, their statements, payouts and the payout report. */
final class PartnerAdminController
{
    private function seo(string $title): array
    {
        return ['title' => $title . ' | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'];
    }

    private function guard(): void
    {
        Auth::requirePermission('partners.manage');
    }

    private function guardPost(string $back = 'admin/partners'): void
    {
        $this->guard();
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect($back);
        }
    }

    private function partnerOr404(int $id): array
    {
        $partner = PartnerService::make()->find($id);
        if (!$partner) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            exit;
        }
        return $partner;
    }

    private static function date(?string $v, string $fallback): string
    {
        $v = trim((string)$v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : $fallback;
    }

    // ---------------------------------------------------------------- partners

    public function index(): void
    {
        $this->guard();
        $service = PartnerService::make();
        view('admin/partners', [
            'seo' => $this->seo('Partners'),
            'partners' => $service->all(),
            'readyTotals' => $service->readyTotals(),
        ]);
    }

    public function form(?int $id = null): void
    {
        $this->guard();
        $partner = $id ? $this->partnerOr404($id) : null;
        $old = $_SESSION['old_partner'] ?? null;
        unset($_SESSION['old_partner']);
        view('admin/partner-form', [
            'seo' => $this->seo($id ? 'Edit Partner' : 'Add Partner'),
            'partner' => $old ?? $partner,
            'id' => $id,
        ]);
    }

    public function save(): void
    {
        $this->guardPost();
        $service = PartnerService::make();
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        if ($id) $this->partnerOr404($id);
        [$data, $errors] = $service->clean($_POST);
        if ($errors) {
            $_SESSION['old_partner'] = array_diff_key($_POST, ['csrf_token' => 1]);
            flash('error', implode(' ', $errors));
            redirect($id ? 'admin/partners/' . $id . '/edit' : 'admin/partners/new');
        }
        $savedId = $service->save($data, $id);
        $name = PartnerService::fullName($data);
        AuditService::make()->log($id ? 'partner.updated' : 'partner.created', ($id ? 'Updated' : 'Added') . " partner {$name}.", null, 'partner', $savedId);
        flash('success', ($id ? 'Saved ' : 'Added ') . $name . '.' . ($id ? '' : ' Now open a car (Fleet → Edit) and choose them as the owner.'));
        redirect('admin/partners/' . $savedId);
    }

    /** Partner page: cars, money ready to pay, waiting, upcoming, payout history. */
    public function show(int $id): void
    {
        $this->guard();
        $partner = $this->partnerOr404($id);
        $service = PartnerService::make();
        $upTo = isset($_GET['upto']) ? self::date($_GET['upto'], date('Y-m-d')) : null;
        view('admin/partner', [
            'seo' => $this->seo(PartnerService::fullName($partner)),
            'partner' => $partner,
            'cars' => $service->carsFor($id),
            'statement' => $service->statement($id, $upTo),
            'upTo' => $upTo,
            'upcoming' => $service->upcoming($id),
            'payouts' => $service->payouts($id),
        ]);
    }

    public function recordPayout(int $id): void
    {
        $this->guardPost('admin/partners/' . $id);
        $partner = $this->partnerOr404($id);
        try {
            $result = PartnerService::make()->recordPayout(
                $id,
                (array)($_POST['booking_ids'] ?? []),
                (string)($_POST['method'] ?? $partner['payout_method']),
                (string)($_POST['reference'] ?? ''),
                (string)($_POST['paid_at'] ?? 'now'),
                (string)($_POST['notes'] ?? ''),
                Auth::id()
            );
            AuditService::make()->log('partner.payout', 'Recorded payout of ' . money($result['amount']) . ' to ' . PartnerService::fullName($partner) . " for {$result['count']} booking(s).", null, 'partner_payout', $result['id']);
            flash('success', 'Payout of ' . money($result['amount']) . ' recorded for ' . $result['count'] . ' booking(s). You can print or send the statement from the payout history.');
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/partners/' . $id);
    }

    // ------------------------------------------------------------- statements

    /** Printable statement: a recorded payout (?payout=ID) or what is ready now. */
    public function statement(int $id): void
    {
        $this->guard();
        $partner = $this->partnerOr404($id);
        $service = PartnerService::make();
        $payout = null;
        if (!empty($_GET['payout'])) {
            $payout = $service->payout((int)$_GET['payout']);
            if (!$payout || (int)$payout['partner_id'] !== $id) {
                http_response_code(404);
                view('404', ['seo' => seo_for('home')]);
                return;
            }
            $lines = $service->payoutLines((int)$payout['id']);
        } else {
            $lines = $service->statement($id)['ready'];
        }
        view('admin/partner-statement', [
            'partner' => $partner,
            'payout' => $payout,
            'lines' => $lines,
            'cars' => $service->carsFor($id),
        ]);
    }

    /** Printable partner agreement, filled from the partner's details and cars. */
    public function agreement(int $id): void
    {
        $this->guard();
        $partner = $this->partnerOr404($id);
        view('admin/partner-agreement', [
            'partner' => $partner,
            'cars' => PartnerService::make()->agreementCars($id),
        ]);
    }

    // ------------------------------------------------------------------ report

    public function report(): void
    {
        $this->guard();
        [$from, $to, $partnerId] = $this->reportFilters();
        $service = PartnerService::make();
        $lines = $service->report($from, $to, $partnerId);
        $byPartner = [];
        foreach ($lines as $l) {
            $pid = (int)$l['partner_id'];
            $byPartner[$pid] ??= ['name' => trim($l['partner_first_name'] . ' ' . $l['partner_last_name']), 'bookings' => 0, 'collected' => 0.0, 'shared' => 0.0, 'commission' => 0.0, 'partner_share' => 0.0, 'paid_out' => 0.0, 'unpaid' => 0.0];
            $t = &$byPartner[$pid];
            $t['bookings']++;
            $t['collected'] += $l['collected'];
            $t['shared'] += $l['shared'];
            $t['commission'] += $l['commission'];
            $t['partner_share'] += $l['partner_share'];
            if ($l['partner_payout_id']) $t['paid_out'] += $l['partner_share']; else $t['unpaid'] += $l['partner_share'];
            unset($t);
        }
        view('admin/partners-report', [
            'seo' => $this->seo('Partner Payout Report'),
            'from' => $from, 'to' => $to, 'partnerId' => $partnerId,
            'partners' => $service->all(),
            'lines' => $lines,
            'byPartner' => $byPartner,
        ]);
    }

    public function reportCsv(): void
    {
        $this->guard();
        [$from, $to, $partnerId] = $this->reportFilters();
        $lines = PartnerService::make()->report($from, $to, $partnerId);
        $c = [PartnerService::class, 'csvCell'];

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bigkahuna-partner-payouts-' . $from . '-to-' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel shows KES amounts and names correctly
        fputcsv($out, ['Partner', 'Booking ref', 'Car', 'Plate', 'Customer', 'Pickup', 'Returned', 'Days', 'Booking total (KES)', 'Driver fee (KES)', 'Driver fee estimated', 'Car hire (KES)', 'Collected (KES)', 'Shared (KES)', 'Commission %', 'Big Kahuna commission (KES)', 'Partner share (KES)', 'Paid out', 'Payout ID']);
        foreach ($lines as $l) {
            fputcsv($out, array_map($c, [
                trim($l['partner_first_name'] . ' ' . $l['partner_last_name']), $l['booking_ref'], $l['car_name'], $l['plate_number'],
                trim($l['first_name'] . ' ' . $l['last_name']), $l['pickup_date'], $l['returned_on'], $l['total_days'],
                number_format((float)$l['total_price'], 2, '.', ''), number_format($l['chauffeur'], 2, '.', ''), $l['chauffeur_estimated'] ? 'yes' : 'no',
                number_format($l['car_hire'], 2, '.', ''), number_format($l['collected'], 2, '.', ''), number_format($l['shared'], 2, '.', ''),
                number_format($l['commission_pct'], 2, '.', ''), number_format($l['commission'], 2, '.', ''), number_format($l['partner_share'], 2, '.', ''),
                $l['partner_payout_id'] ? 'yes' : 'no', $l['partner_payout_id'] ?: '',
            ]));
        }
        fclose($out);
        exit;
    }

    /** @return array{0:string,1:string,2:?int} */
    private function reportFilters(): array
    {
        $from = self::date($_GET['from'] ?? null, date('Y-m-01'));
        $to = self::date($_GET['to'] ?? null, date('Y-m-t'));
        if ($from > $to) [$from, $to] = [$to, $from];
        $partnerId = !empty($_GET['partner_id']) ? (int)$_GET['partner_id'] : null;
        return [$from, $to, $partnerId];
    }
}
