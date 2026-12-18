<?php
declare(strict_types=1);

final class AdminController
{
    public function whatsapp(): void
    {
        Auth::requirePermission('messages.view');
        $inbox=WhatsAppInboxService::make();
        $selected=!empty($_GET['conversation'])?(int)$_GET['conversation']:null;
        $conversation=$selected?$inbox->findConversation($selected):null;
        if($conversation) $inbox->markRead($selected);
        view('admin/whatsapp',[
            'seo'=>['title'=>'WhatsApp Inbox | Admin','description'=>'','keywords'=>'','og_image'=>'','robots'=>'noindex, nofollow'],
            'conversations'=>$inbox->conversations(),
            'conversation'=>$conversation,
            'messages'=>$conversation?$inbox->messages($selected):[],
        ]);
    }

    public function whatsappReply(int $id): void
    {
        Auth::requirePermission('messages.view');
        if(!verify_csrf()){flash('error','Session expired. Please try again.');redirect('admin/whatsapp?conversation='.$id);}
        try{ WhatsAppInboxService::make()->sendReply($id,(string)($_POST['message']??'')); flash('success','WhatsApp reply sent.'); }
        catch(Throwable $e){ error_log('[WHATSAPP REPLY] '.$e->getMessage()); flash('error',$e->getMessage()); }
        redirect('admin/whatsapp?conversation='.$id);
    }

    public function whatsappStatus(int $id): void
    {
        Auth::requirePermission('messages.view');
        if(!verify_csrf()){flash('error','Session expired.');redirect('admin/whatsapp?conversation='.$id);}
        try{WhatsAppInboxService::make()->updateStatus($id,(string)($_POST['status']??'open'));flash('success','Conversation updated.');}
        catch(Throwable $e){flash('error',$e->getMessage());}
        redirect('admin/whatsapp?conversation='.$id);
    }

    public function dashboard(): void
    {
        Auth::requireLogin();

        $bookingService = BookingService::make();
        $carService = CarService::make();
        $contactService = ContactService::make();

        view('admin/dashboard', [
            'seo'            => ['title' => 'Dashboard | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'bookingCounts'  => $bookingService->countByStatus(),
            'recentBookings' => array_slice($bookingService->all(), 0, 5),
            'upcomingBookings' => $bookingService->upcoming(8),
            'totalCars'      => count($carService->all()),
            'newMessages'    => count(array_filter($contactService->all(), fn($m) => $m['status'] === 'new')),
            'operationalStats' => $bookingService->operationalStats(date('Y-m-01'), date('Y-m-t')),
            'manualPaymentsPending' => PaymentService::make()->pendingManualVerificationCount(),
            'gatewayBreakdown' => PaymentService::make()->completedTotalsByGateway(date('Y-m-01'), date('Y-m-t')),
            'fleetStats' => $carService->fleetStats(),
            'fleetAlerts' => $carService->fleetAlerts(),
            'activityCount' => AuditService::make()->countSince(date('Y-m-d 00:00:00')),
            'todayPickupCount' => count(array_filter($bookingService->upcoming(50), fn($b) => date('Y-m-d', strtotime($b['pickup_date'])) === date('Y-m-d'))),
            'unreadWhatsAppCount' => count(WhatsAppInboxService::make()->conversations(true)),
        ]);
    }

    // ---------------------------------------------------------------
    // Data Purge (super admin only)
    // ---------------------------------------------------------------
    public function purgeData(): void
    {
        Auth::requireLogin();
        if ((Auth::user()['role'] ?? '') !== 'super_admin') {
            http_response_code(403);
            die('403 — Only the super administrator can access data purge.');
        }

        $db = Database::connection();
        $counts = [];
        foreach (['bookings', 'payments', 'rental_inspections', 'rental_charges', 'contact_messages'] as $table) {
            $counts[$table] = (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        }

        view('admin/purge-data', [
            'seo' => ['title' => 'Purge Data | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'counts' => $counts,
        ]);
    }

    public function purgeDataExecute(): void
    {
        Auth::requireLogin();
        if ((Auth::user()['role'] ?? '') !== 'super_admin') {
            http_response_code(403);
            die('403 — Only the super administrator can purge data.');
        }
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/purge-data');
        }

        $confirmation = trim((string) ($_POST['confirmation'] ?? ''));
        if ($confirmation !== 'PURGE TRANSACTION DATA') {
            flash('error', 'Type PURGE TRANSACTION DATA exactly to confirm the destructive action.');
            redirect('admin/purge-data');
        }

        $selected = $_POST['datasets'] ?? [];
        if (!is_array($selected) || !$selected) {
            flash('error', 'Select at least one data set to purge.');
            redirect('admin/purge-data');
        }

        $allowed = ['bookings', 'payments', 'rental_history', 'contact_messages'];
        $selected = array_values(array_intersect($allowed, array_map('strval', $selected)));
        if (!$selected) {
            flash('error', 'No valid data set was selected.');
            redirect('admin/purge-data');
        }

        $db = Database::connection();
        $deleted = [];

        try {
            $db->beginTransaction();

            // A booking purge intentionally removes its dependent transaction records.
            // Payments/inspections/charges use ON DELETE CASCADE from bookings.
            if (in_array('bookings', $selected, true)) {
                $deleted['bookings'] = (int) $db->exec('DELETE FROM bookings');
            }

            if (in_array('payments', $selected, true) && !in_array('bookings', $selected, true)) {
                $deleted['payments'] = (int) $db->exec('DELETE FROM payments');
            }

            if (in_array('rental_history', $selected, true) && !in_array('bookings', $selected, true)) {
                $deleted['rental_inspections'] = (int) $db->exec('DELETE FROM rental_inspections');
                $deleted['rental_charges'] = (int) $db->exec('DELETE FROM rental_charges');
            }

            if (in_array('contact_messages', $selected, true)) {
                $deleted['contact_messages'] = (int) $db->exec('DELETE FROM contact_messages');
            }

            $db->commit();
            if (in_array('bookings', $selected, true)) {
                // Booking document rows were removed with the bookings; remove the files too.
                BookingDocumentService::make()->removeOrphanFiles();
            }

            $parts = [];
            if (in_array('bookings', $selected, true)) {
                $parts[] = 'bookings and their related payment/rental records';
            } else {
                if (isset($deleted['payments'])) $parts[] = 'payments';
                if (isset($deleted['rental_inspections']) || isset($deleted['rental_charges'])) $parts[] = 'rental history';
            }
            if (isset($deleted['contact_messages'])) $parts[] = 'contact messages';

            flash('success', 'Purge completed: ' . implode(', ', $parts) . '. Protected accounts, RBAC, settings and fleet master data were not touched.');
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[DATA PURGE] ' . $e->getMessage());
            flash('error', 'Purge failed. No changes were committed.');
        }

        redirect('admin/purge-data');
    }

    // ---------------------------------------------------------------
    // Cars
    // ---------------------------------------------------------------
    public function cars(): void
    {
        Auth::requirePermission('cars.view');
        view('admin/cars', [
            'seo'  => ['title' => 'Manage Fleet | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'cars' => CarService::make()->all(),
        ]);
    }

    public function carForm(?int $id = null): void
    {
        Auth::requirePermission('cars.manage');
        $car = $id ? CarService::make()->find($id) : null;

        view('admin/car-form', [
            'seo'        => ['title' => ($id ? 'Edit' : 'Add') . ' Car | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'car'        => $car,
            'categories' => CarService::make()->allCategories(),
            'gallery'    => $id ? CarService::make()->gallery($id) : [],
        ]);
    }

    public function saveCar(): void
    {
        Auth::requirePermission('cars.manage');
        // Photos bigger than post_max_size arrive as an empty request; say so
        // instead of the misleading "Session expired".
        $postLimit = trim((string) ini_get('post_max_size'));
        $postBytes = (int) $postLimit * match (strtolower(substr($postLimit, -1))) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
        if (empty($_POST) && $postBytes > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $postBytes) {
            flash('error', 'Those photos were too large to send in one save (limit ' . $postLimit . 'B). Please add them in smaller batches.');
            redirect('admin/cars');
        }
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/cars');
        }

        $carService = CarService::make();
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;

        if (($_POST['pricing_mode'] ?? 'fixed') !== 'quote' && (float) ($_POST['price_per_day'] ?? 0) <= 0) {
            flash('error', 'Enter a daily price, or set Pricing to "Request a Quote".');
            redirect($id ? 'admin/cars/' . $id . '/edit' : 'admin/cars/new');
        }

        // 'booked' (on hire) is owned by the handover checkout/return flow;
        // it can be kept on save but never chosen by hand.
        $currentStatus = $id ? ($carService->find($id)['status'] ?? null) : null;
        if (($_POST['status'] ?? '') === 'booked' && $currentStatus !== 'booked') {
            $_POST['status'] = 'available';
        }

        $imagePath = $_POST['existing_image'] ?? null;
        $uploadErrors = [];
        if (!empty($_FILES['image']['name'])) {
            $uploaded = $this->handleUpload($_FILES['image'], $uploadError);
            if ($uploaded) {
                $imagePath = $uploaded;
            } elseif ($uploadError) {
                $uploadErrors[] = 'Main photo: ' . $uploadError;
            }
        }

        $data = $_POST;
        $data['image_path'] = $imagePath;

        if ($id) {
            $carService->update($id, $data);
            $savedId = $id;
            flash('success', 'Car updated successfully.');
        } else {
            $savedId = $carService->create($data);
            flash('success', 'Car added. You can now add gallery photos below.');
        }

        // Owner (Big Kahuna or a partner) — only people who manage partners
        // see these fields, so leave the owner alone when they are absent.
        if (Auth::can('partners.manage') && array_key_exists('partner_id', $_POST)) {
            $before = $id ? ($carService->find($id) ?? []) : [];
            $partnerId = (int)$_POST['partner_id'] ?: null;
            $pctRaw = trim((string)($_POST['partner_commission_pct'] ?? ''));
            $pct = $pctRaw !== '' && is_numeric($pctRaw) ? (float)$pctRaw : null;
            PartnerService::make()->assignCar((int)$savedId, $partnerId, $pct);
            if ((int)($before['partner_id'] ?? 0) !== (int)$partnerId || (string)($before['partner_commission_pct'] ?? '') !== (string)($pct ?? '')) {
                AuditService::make()->log('car.owner_changed', 'Car owner set to ' . ($partnerId ? ('partner #' . $partnerId . ($pct !== null ? " at {$pct}% commission" : '')) : 'Big Kahuna') . '.', null, 'car', (int)$savedId);
            }
        }

        // Extra gallery photos (multi-file input: gallery_images[])
        if (!empty($_FILES['gallery_images']['name'][0])) {
            $count = count($_FILES['gallery_images']['name']);
            for ($i = 0; $i < $count; $i++) {
                if ($_FILES['gallery_images']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $file = [
                    'name'     => $_FILES['gallery_images']['name'][$i],
                    'type'     => $_FILES['gallery_images']['type'][$i],
                    'tmp_name' => $_FILES['gallery_images']['tmp_name'][$i],
                    'error'    => $_FILES['gallery_images']['error'][$i],
                    'size'     => $_FILES['gallery_images']['size'][$i],
                ];
                $path = $this->handleUpload($file, $uploadError);
                if ($path) {
                    $carService->addGalleryImage($savedId, $path);
                } elseif ($uploadError) {
                    $uploadErrors[] = basename((string) $file['name']) . ': ' . $uploadError;
                }
            }
        }
        if ($uploadErrors) {
            flash('error', 'Some photos were not saved. ' . implode(' ', array_slice($uploadErrors, 0, 5)));
        }

        // Edits go back to the fleet list; a new car stays open so gallery
        // photos (which need a saved car) can be added straight away.
        redirect($id ? 'admin/cars' : 'admin/cars/' . $savedId . '/edit');
    }

    public function deleteCarImage(int $imageId): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/cars');
        }
        $carService = CarService::make();
        $image = $carService->findGalleryImage($imageId);
        if ($image) {
            $carService->deleteGalleryImage($imageId);
            // Remove the file and its WebP copies unless another car still uses it.
            $db = Database::connection();
            $stillUsed = $db->prepare('SELECT (SELECT COUNT(*) FROM cars WHERE image_path = :a) + (SELECT COUNT(*) FROM car_images WHERE image_path = :b)');
            $stillUsed->execute([':a' => $image['image_path'], ':b' => $image['image_path']]);
            if ((int) $stillUsed->fetchColumn() === 0) {
                ImageService::make()->delete((string) $image['image_path']);
            }
            flash('success', 'Photo removed.');
            redirect('admin/cars/' . (int) $image['car_id'] . '/edit');
        }
        flash('error', 'Photo not found.');
        redirect('admin/cars');
    }

    /**
     * Fleet list switch: puts a car live on the website (available) or back
     * to draft. Cars on hire, in maintenance or retired are left alone.
     */
    public function toggleCarVisibility(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/cars');
        }
        $car = CarService::make()->find($id);
        if (!$car) {
            flash('error', 'Car not found.');
            redirect('admin/cars');
        }
        if (!in_array($car['status'], ['available', 'draft'], true)) {
            $state = ['booked' => 'on hire', 'maintenance' => 'in maintenance', 'retired' => 'retired'][$car['status']] ?? $car['status'];
            flash('error', $car['name'] . ' is ' . $state . ', so it cannot be switched here. Change its status from the car edit page.');
            redirect('admin/cars');
        }
        $goLive = $car['status'] === 'draft';
        $newStatus = $goLive ? 'available' : 'draft';
        Database::connection()->prepare('UPDATE cars SET status = :s WHERE id = :id AND status = :old')
            ->execute([':s' => $newStatus, ':id' => $id, ':old' => $car['status']]);
        AuditService::make()->log('car.visibility', $car['name'] . ($goLive ? ' put live on the website.' : ' moved to draft (hidden from the website).'), null, 'car', $id);
        $note = '';
        if ($goLive && empty($car['image_path'])) $note .= ' It has no photo yet, so customers will see a placeholder.';
        if ($goLive && ($car['pricing_mode'] ?? 'fixed') !== 'quote' && (float) $car['price_per_day'] <= 0) $note .= ' It has no daily price, so customers will be asked to request a quote.';
        flash($goLive && $note ? 'warning' : 'success', $car['name'] . ($goLive ? ' is now live on the website.' : ' is now a draft and hidden from customers.') . $note);
        redirect('admin/cars');
    }

    /** Fleet list switch: shows or hides a car in the homepage "featured" section. */
    public function toggleCarFeatured(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/cars');
        }
        $car = CarService::make()->find($id);
        if (!$car) {
            flash('error', 'Car not found.');
            redirect('admin/cars');
        }
        $featured = empty($car['featured']) ? 1 : 0;
        $db = Database::connection();
        $db->prepare('UPDATE cars SET featured = :f WHERE id = :id')->execute([':f' => $featured, ':id' => $id]);
        AuditService::make()->log('car.featured', $car['name'] . ($featured ? ' featured on the homepage.' : ' removed from the homepage featured list.'), null, 'car', $id);

        $message = $car['name'] . ($featured ? ' is now featured.' : ' is no longer featured.');
        if ($featured) {
            if (!in_array($car['status'], ['available', 'booked', 'maintenance'], true)) {
                $message .= ' It will appear on the homepage once it is live (it is ' . $car['status'] . ' now).';
            }
            $liveFeatured = (int) $db->query("SELECT COUNT(*) FROM cars WHERE featured = 1 AND status NOT IN ('retired','draft')")->fetchColumn();
            if ($liveFeatured > 6) {
                $message .= ' Note: ' . $liveFeatured . ' live cars are featured, but the homepage shows only the 6 newest.';
            }
        }
        flash('success', $message);
        redirect('admin/cars');
    }

    public function deleteCar(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/cars');
        }
        CarService::make()->delete($id);
        flash('success', 'Car removed.');
        redirect('admin/cars');
    }

    /**
     * Saves a car photo (real JPG/PNG/WebP only, max 8 MB) and makes the
     * 480/800/1200 px WebP copies used by the public pages.
     */
    private function handleUpload(array $file, ?string &$error = null): ?string
    {
        return ImageService::make()->storeUpload($file, '/assets/images/cars', 'car', $error);
    }

    // ---------------------------------------------------------------
    // Bookings
    // ---------------------------------------------------------------
    public function calendar(): void
    {
        Auth::requirePermission('bookings.view');

        $month = trim($_GET['month'] ?? date('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }

        $start = new DateTime($month . '-01');
        $calendarBookings = BookingService::make()->forCalendar($month);

        view('admin/booking-calendar', [
            'seo' => ['title' => 'Booking Calendar | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'month' => $month,
            'monthLabel' => $start->format('F Y'),
            'calendarBookings' => $calendarBookings,
            'cars' => CarService::make()->all(),
        ]);
    }

    public function reports(): void
    {
        Auth::requirePermission('bookings.view');

        $from = trim($_GET['from'] ?? date('Y-m-01'));
        $to = trim($_GET['to'] ?? date('Y-m-t'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-t');

        $bookingService = BookingService::make();
        $bookings = $bookingService->searchAdmin(['from' => $from, 'to' => $to]);
        $stats = $bookingService->operationalStats($from, $to);

        view('admin/reports', [
            'seo' => ['title' => 'Reports | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'from' => $from,
            'to' => $to,
            'bookings' => $bookings,
            'stats' => $stats,
        ]);
    }

    public function exportBookingsCsv(): void
    {
        Auth::requirePermission('bookings.view');

        $from = trim($_GET['from'] ?? date('Y-m-01'));
        $to = trim($_GET['to'] ?? date('Y-m-t'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-t');

        $bookings = BookingService::make()->searchAdmin(['from' => $from, 'to' => $to]);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bigkahuna-bookings-' . $from . '-to-' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Booking Ref','Customer','Phone','Email','Car','Plate','Pickup','Return','Driver','Status','Total (KES)']);
        foreach ($bookings as $b) {
            fputcsv($out, [
                $b['booking_ref'], $b['full_name'], $b['phone'], $b['email'], $b['car_name'],
                $b['plate_number'], $b['pickup_date'], $b['return_date'],
                $b['driver_option'], $b['status'], $b['total_price'],
            ]);
        }
        fclose($out);
        exit;
    }

    public function bookings(): void
    {
        Auth::requirePermission('bookings.view');
        $filters = [
            'q' => trim($_GET['q'] ?? ''),
            'status' => trim($_GET['status'] ?? ''),
            'car_id' => trim($_GET['car_id'] ?? ''),
            'from' => trim($_GET['from'] ?? ''),
            'to' => trim($_GET['to'] ?? ''),
        ];
        $bookings = BookingService::make()->searchAdmin($filters);
        $bookingIds = array_column($bookings, 'id');
        $payments = PaymentService::make()->forBookings($bookingIds);

        view('admin/bookings', [
            'seo'      => ['title' => 'Bookings | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'bookings' => $bookings,
            'payments' => $payments,
            'filters'  => $filters,
            'cars'     => CarService::make()->all(),
        ]);
    }

    /**
     * Standalone Payments screen — every payment attempt across every
     * gateway, filterable independently of bookings. Also doubles as the
     * manual-verification queue via the "needs_verification" quick filter.
     */
    public function payments(): void
    {
        Auth::requirePermission('bookings.view');

        $filters = [
            'q' => trim($_GET['q'] ?? ''),
            'status' => trim($_GET['status'] ?? ''),
            'gateway' => trim($_GET['gateway'] ?? ''),
            'from' => trim($_GET['from'] ?? ''),
            'to' => trim($_GET['to'] ?? ''),
            'needs_verification' => !empty($_GET['needs_verification']) ? '1' : '',
        ];

        $paymentService = PaymentService::make();

        view('admin/payments', [
            'seo'      => ['title' => 'Payments | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'payments' => $paymentService->searchAdmin($filters),
            'filters'  => $filters,
            'manualPaymentsPending' => $paymentService->pendingManualVerificationCount(),
            'gatewayBreakdown' => $paymentService->completedTotalsByGateway(date('Y-m-01'), date('Y-m-t')),
        ]);
    }

    public function bookingDetail(int $id): void
    {
        Auth::requirePermission('bookings.view');
        $booking = BookingService::make()->find($id);

        if (!$booking) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        view('admin/booking-detail', [
            'seo'     => ['title' => 'Booking ' . $booking['booking_ref'] . ' | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'booking' => $booking,
            'payment' => PaymentService::make()->latestForBooking($id),
            'activity' => AuditService::make()->forBooking($id, 50),
        ]);
    }

    /**
     * Same printable receipt customers get, reachable from the admin
     * booking detail page so staff can reprint or forward a copy.
     */
    public function bookingReceipt(int $id): void
    {
        Auth::requirePermission('bookings.view');
        $booking = BookingService::make()->find($id);

        if (!$booking) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        $payment = PaymentService::make()->latestCompletedForBooking($id);
        if (!$payment) {
            flash('error', 'This booking has no completed payment to generate a receipt for.');
            redirect('admin/bookings/' . $id);
        }

        view('receipt', [
            'booking' => $booking,
            'payment' => $payment,
            'isAdmin' => true,
            'backUrl' => base_url('admin/bookings/' . $id),
        ]);
    }

    public function paymentReceipt(int $paymentId): void
    {
        Auth::requirePermission('bookings.view');
        $payment = PaymentService::make()->findById($paymentId);
        if (!$payment || ($payment['status'] ?? '') !== 'completed') {
            http_response_code(404);
            view('404', ['seo'=>seo_for('home')]);
            return;
        }
        $booking = BookingService::make()->find((int)$payment['booking_id']);
        if (!$booking) {
            http_response_code(404);
            view('404', ['seo'=>seo_for('home')]);
            return;
        }
        view('receipt', [
            'booking'=>$booking,
            'payment'=>$payment,
            'isAdmin'=>true,
            'backUrl'=>base_url('admin/bookings/'.(int)$booking['id']),
        ]);
    }

    public function fleet(): void
    {
        Auth::requirePermission('cars.view');
        $carService=CarService::make();
        view('admin/fleet',[
            'seo'=>['title'=>'Fleet Operations | Admin','description'=>'','keywords'=>'','og_image'=>'','robots'=>'noindex, nofollow'],
            'cars'=>$carService->all(),
            'stats'=>$carService->fleetStats(),
            'alerts'=>$carService->fleetAlerts(),
        ]);
    }

    public function vehicleOperations(int $id): void
    {
        Auth::requirePermission('cars.view');
        $carService=CarService::make();
        $car=$carService->find($id);
        if(!$car){
            http_response_code(404);
            view('404',['seo'=>seo_for('home')]);
            return;
        }
        view('admin/vehicle-operations',[
            'seo'=>['title'=>'Fleet · '. $car['name'].' | Admin','description'=>'','keywords'=>'','og_image'=>'','robots'=>'noindex, nofollow'],
            'car'=>$car,
            'maintenance'=>$carService->maintenance($id),
            'documents'=>$carService->documents($id),
            'odometer'=>$carService->odometerLogs($id,25),
            'latestOdometer'=>$carService->latestOdometer($id),
        ]);
    }

    public function createMaintenance(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if(!verify_csrf()){ flash('error','Session expired.'); redirect('admin/fleet/'.$id); }
        try{
            CarService::make()->createMaintenance($id,Auth::id(),$_POST);
            flash('success','Maintenance item added.');
        }catch(Throwable $e){ error_log('[MAINTENANCE CREATE ERROR] '.$e->getMessage()); flash('error',$e->getMessage()); }
        redirect('admin/fleet/'.$id);
    }

    public function updateMaintenance(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if(!verify_csrf()){ flash('error','Session expired.'); redirect('admin/fleet'); }
        $item=CarService::make()->maintenanceFind($id);
        if(!$item){ flash('error','Maintenance item not found.'); redirect('admin/fleet'); }
        $status=$_POST['status']??'';
        if(CarService::make()->updateMaintenanceStatus($id,$status,Auth::id())) flash('success','Maintenance status updated.');
        else flash('error','Invalid maintenance status.');
        redirect('admin/fleet/'.$item['car_id']);
    }

    public function uploadVehicleDocument(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if(!verify_csrf()){ flash('error','Session expired.'); redirect('admin/fleet/'.$id); }

        $path=null;
        if(isset($_FILES['document']) && $_FILES['document']['error']!==UPLOAD_ERR_NO_FILE){
            $path=$this->handleDocumentUpload($_FILES['document']);
            if(!$path){
                flash('error','Document upload failed. Allowed: PDF, JPG, JPEG, PNG, WEBP. Maximum 5MB.');
                redirect('admin/fleet/'.$id);
            }
        }

        try{
            CarService::make()->createDocument($id,Auth::id(),[
                'document_type'=>$_POST['document_type']??'other',
                'title'=>$_POST['title']??'Vehicle document',
                'document_number'=>$_POST['document_number']??'',
                'file_path'=>$path,
                'issued_date'=>$_POST['issued_date']??'',
                'expiry_date'=>$_POST['expiry_date']??'',
                'notes'=>$_POST['notes']??'',
            ]);
            flash('success','Vehicle document saved.');
        }catch(Throwable $e){ error_log('[DOCUMENT CREATE ERROR] '.$e->getMessage()); flash('error',$e->getMessage()); }
        redirect('admin/fleet/'.$id);
    }

    public function updateVehicleDocument(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if(!verify_csrf()){ flash('error','Session expired.'); redirect('admin/fleet'); }
        $doc=CarService::make()->documentFind($id);
        if(!$doc){ flash('error','Document not found.'); redirect('admin/fleet'); }
        $status=$_POST['status']??'';
        if(CarService::make()->markDocumentStatus($id,$status)) flash('success','Document status updated.');
        else flash('error','Invalid document status.');
        redirect('admin/fleet/'.$doc['car_id']);
    }

    public function deleteVehicleDocument(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if(!verify_csrf()){ flash('error','Session expired.'); redirect('admin/fleet'); }
        $service=CarService::make();
        $doc=$service->documentFind($id);
        if(!$doc){ flash('error','Document not found.'); redirect('admin/fleet'); }
        $service->markDocumentStatus($id,'replaced');
        if(!empty($doc['file_path'])){
            $fullPath=$this->resolveVehicleDocumentPath((string)$doc['file_path']);
            if($fullPath && is_file($fullPath)) @unlink($fullPath);
        }
        flash('success','Vehicle document archived.');
        redirect('admin/fleet/'.$doc['car_id']);
    }

    public function addOdometer(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if(!verify_csrf()){ flash('error','Session expired.'); redirect('admin/fleet/'.$id); }
        try{
            $reading=(float)($_POST['reading_km']??0);
            if($reading<0) throw new RuntimeException('Enter a valid odometer reading.');
            CarService::make()->logOdometer($id,Auth::id(),$reading,'manual',null,$_POST['notes']??'');
            flash('success','Odometer reading recorded.');
        }catch(Throwable $e){ flash('error',$e->getMessage()); }
        redirect('admin/fleet/'.$id);
    }

    private function handleDocumentUpload(array $file): ?string
    {
        $allowed=['pdf','jpg','jpeg','png','webp'];
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) return null;
        if(($file['size']??0)>5*1024*1024) return null;
        $ext=strtolower(pathinfo($file['name']??'',PATHINFO_EXTENSION));
        if(!in_array($ext,$allowed,true)) return null;
        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $mime = $finfo ? (string)finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        $allowedMimes = ['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
        if ($mime !== ($allowedMimes[$ext] ?? '')) return null;
        $filename=uniqid('vehicle_doc_',true).'.'.$ext;
        $privateDir = APP_ROOT . '/storage/private/vehicle-documents';
        if (!is_dir($privateDir) && !mkdir($privateDir, 0750, true) && !is_dir($privateDir)) {
            return null;
        }
        $filename = 'vehicle_doc_' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $privateDir . '/' . $filename)) return null;
        return 'private://vehicle-documents/' . $filename;
    }

    public function downloadVehicleDocument(int $id): void
    {
        Auth::requirePermission('cars.view');
        $doc = CarService::make()->documentFind($id);
        if (!$doc || empty($doc['file_path'])) {
            http_response_code(404);
            echo 'Document not found.';
            return;
        }

        $path = $this->resolveVehicleDocumentPath((string)$doc['file_path']);
        if (!$path || !is_file($path) || !is_readable($path)) {
            http_response_code(404);
            echo 'Document file is unavailable.';
            return;
        }

        $mime = function_exists('mime_content_type') ? (mime_content_type($path) ?: 'application/octet-stream') : 'application/octet-stream';
        $allowedMime = ['application/pdf','image/jpeg','image/png','image/webp'];
        if (!in_array($mime, $allowedMime, true)) $mime = 'application/octet-stream';
        $filename = basename($path);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
    }

    private function resolveVehicleDocumentPath(string $storedPath): ?string
    {
        if (str_starts_with($storedPath, 'private://vehicle-documents/')) {
            $filename = basename(substr($storedPath, strlen('private://vehicle-documents/')));
            if ($filename === '' || $filename !== basename($filename)) return null;
            return APP_ROOT . '/storage/private/vehicle-documents/' . $filename;
        }

        // Backwards compatibility for documents uploaded by earlier phases.
        if (str_starts_with($storedPath, '/assets/images/cars/')) {
            $relative = ltrim($storedPath, '/');
            $candidate = APP_ROOT . '/public_html/' . $relative;
            return realpath($candidate) ?: null;
        }
        return null;
    }

    public function handover(int $id): void
    {
        Auth::requirePermission('bookings.view');
        $snapshot = BookingService::make()->rentalSnapshot($id);
        if (!$snapshot) {
            http_response_code(404);
            view('404', ['seo'=>seo_for('home')]);
            return;
        }

        $paymentService = PaymentService::make();
        $paidAmount = $paymentService->completedTotalForBooking($id);
        $remainingBalance = max(0.0, round((float)$snapshot['booking']['total_price'] - $paidAmount, 2));

        view('admin/rental-handover', [
            'seo' => ['title'=>'Rental Handover · '.$snapshot['booking']['booking_ref'].' | Admin','description'=>'','keywords'=>'','og_image'=>'','robots'=>'noindex, nofollow'],
            'snapshot'=>$snapshot,
            'paidAmount'=>$paidAmount,
            'remainingBalance'=>$remainingBalance,
            'mpesaEnabled'=>PaymentController::promptAvailable(),
            'lateGraceMinutes'=>(int)setting('rental','late_return_grace_minutes','30'),
            'extraMileageRate'=>(float)setting('rental','extra_mileage_rate_per_km','0'),
        ]);
    }

    public function checkoutBooking(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if (!verify_csrf()) {
            flash('error','Session expired.');
            redirect('admin/bookings/'.$id.'/handover');
        }

        $ack=!empty($_POST['customer_acknowledged']);
        if (!$ack) {
            flash('error','Customer acknowledgement is required before vehicle checkout.');
            redirect('admin/bookings/'.$id.'/handover');
        }

        try {
            BookingService::make()->checkout($id,Auth::id(),[
                'odometer_km'=>$_POST['odometer_km']??'',
                'fuel_level'=>$_POST['fuel_level']??'',
                'condition_notes'=>$_POST['condition_notes']??'',
                'damage_notes'=>$_POST['damage_notes']??'',
                'customer_acknowledged'=>1,
                'customer_name'=>$_POST['customer_name']??'',
            ]);
            AuditService::make()->log('rental.checked_out', 'Vehicle checked out and rental started.', $id, 'booking', $id);
            $booking=BookingService::make()->find($id);
            if($booking) NotificationService::make()->notifyBookingStatusChanged($booking,'ongoing');
            flash('success','Vehicle checked out successfully. Booking is now ongoing.');
        } catch(Throwable $e) {
            error_log('[CHECKOUT ERROR] '.$e->getMessage());
            flash('error',$e->getMessage());
        }
        redirect('admin/bookings/'.$id.'/handover');
    }

    public function returnBooking(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if (!verify_csrf()) {
            flash('error','Session expired.');
            redirect('admin/bookings/'.$id.'/handover');
        }

        $booking=BookingService::make()->find($id);
        if(!$booking){
            flash('error','Booking not found.');
            redirect('admin/bookings');
        }

        $checkout=BookingService::make()->latestInspection($id,'checkout');
        $autoCharges=[];
        $returnOdo=trim($_POST['odometer_km']??'');
        $lateGrace=(int)setting('rental','late_return_grace_minutes','30');
        $extraRate=(float)setting('rental','extra_mileage_rate_per_km','0');

        if($returnOdo!=='' && $checkout && $checkout['odometer_km']!==null && $extraRate>0){
            $km=max(0,(float)$returnOdo-(float)$checkout['odometer_km']);
            // If a future mileage allowance is configured, it can be layered
            // on later; Phase 7 only charges when an explicit extra-mileage
            // rate is configured.
            $autoCharges[]=['type'=>'extra_mileage','description'=>'Additional mileage ('.$km.' km)','amount'=>$km*$extraRate];
        }

        try {
            $scheduled=new DateTime($booking['return_date']);
            $actual=new DateTime();
            $grace=(clone $scheduled)->modify('+'.$lateGrace.' minutes');
            if($actual>$grace){
                $daysLate=max(1,(int)ceil(($actual->getTimestamp()-$scheduled->getTimestamp())/86400));
                $autoCharges[]=[
                    'type'=>'late_return',
                    'description'=>'Late return charge ('.$daysLate.' day'.($daysLate>1?'s':'').')',
                    'amount'=>$daysLate*(float)$booking['total_price']/max(1,(int)$booking['total_days'])
                ];
            }

            BookingService::make()->returnVehicle($id,Auth::id(),[
                'odometer_km'=>$returnOdo,
                'fuel_level'=>$_POST['fuel_level']??'',
                'condition_notes'=>$_POST['condition_notes']??'',
                'damage_notes'=>$_POST['damage_notes']??'',
                'customer_acknowledged'=>!empty($_POST['customer_acknowledged']),
                'customer_name'=>$_POST['customer_name']??'',
                'needs_maintenance'=>!empty($_POST['needs_maintenance']),
            ],$autoCharges);

            AuditService::make()->log('rental.returned', 'Vehicle returned and rental completed.', $id, 'booking', $id, ['needs_maintenance' => !empty($_POST['needs_maintenance'])]);
            $booking=BookingService::make()->find($id);
            if($booking) { NotificationService::make()->notifyBookingStatusChanged($booking,'completed'); NotificationService::make()->notifyRentalCompleted($booking); }
            flash('success','Vehicle returned and rental closed successfully.');
        } catch(Throwable $e) {
            error_log('[RETURN ERROR] '.$e->getMessage());
            flash('error',$e->getMessage());
        }
        redirect('admin/bookings/'.$id.'/handover');
    }

    public function addRentalCharge(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if(!verify_csrf()){
            flash('error','Session expired.');
            redirect('admin/bookings/'.$id.'/handover');
        }
        try {
            BookingService::make()->addCharge(
                $id,Auth::id(),
                $_POST['charge_type']??'other',
                trim($_POST['description']??''),
                (float)($_POST['amount']??0)
            );
            flash('success','Additional charge added.');
        } catch(Throwable $e) {
            flash('error',$e->getMessage());
        }
        redirect('admin/bookings/'.$id.'/handover');
    }

    public function updateRentalCharge(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if(!verify_csrf()){
            flash('error','Session expired.');
            redirect('admin/bookings');
        }
        $status=$_POST['status']??'';
        if(BookingService::make()->updateChargeStatus($id,$status)) flash('success','Charge status updated.');
        else flash('error','Invalid charge status.');
        $bookingId=(int)($_POST['booking_id']??0);
        redirect($bookingId ? 'admin/bookings/'.$bookingId.'/handover' : 'admin/bookings');
    }

    public function verifyManualPayment(int $id): void
    {
        Auth::requirePermission('bookings.manage');

        if (!verify_csrf()) {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Session expired. Please refresh the page and try again.'], 419);
            flash('error', 'Session expired.');
            redirect('admin/bookings');
        }

        $returnTo = ($_POST['return'] ?? '') === 'payments' ? 'admin/payments' : null;

        $paymentService = PaymentService::make();
        $payment = $paymentService->findById($id);

        if (!$payment || $payment['payment_method'] !== 'manual') {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Manual payment not found.'], 404);
            flash('error', 'Manual payment not found.');
            redirect($returnTo ?? 'admin/bookings');
        }

        if ($payment['status'] !== 'pending' || empty($payment['mpesa_receipt_number'])) {
            $message = 'This manual payment is not ready for verification.';
            if (wants_json()) json_out(['ok'=>false,'message'=>$message], 422);
            flash('error', $message);
            redirect($returnTo ?? ('admin/bookings/' . (int)$payment['booking_id']));
        }

        $bookingBefore = BookingService::make()->find((int)$payment['booking_id']);
        if (!$bookingBefore || $bookingBefore['status'] !== 'pending') {
            $message = 'Only a pending booking can be confirmed by a deposit payment.';
            if (wants_json()) json_out(['ok'=>false,'message'=>$message], 422);
            flash('error', $message);
            redirect($returnTo ?? ('admin/bookings/' . (int)$payment['booking_id']));
        }

        if (!$paymentService->verifyManual($id, Auth::id())) {
            $message = 'Could not verify this payment. It may already have been processed.';
            if (wants_json()) json_out(['ok'=>false,'message'=>$message], 409);
            flash('error', $message);
            redirect($returnTo ?? ('admin/bookings/' . (int)$payment['booking_id']));
        }

        if (!BookingService::make()->updateStatus((int)$payment['booking_id'], 'confirmed')) {
            $message = 'Payment was verified, but the booking could not be confirmed. Please review it manually.';
            if (wants_json()) json_out(['ok'=>false,'message'=>$message], 500);
            flash('error', $message);
            redirect($returnTo ?? ('admin/bookings/' . (int)$payment['booking_id']));
        }
        AuditService::make()->log('payment.manual_verified', 'Manual M-Pesa payment verified and booking confirmed.', (int)$payment['booking_id'], 'payment', $id, ['amount' => $payment['amount'], 'receipt' => $payment['mpesa_receipt_number']]);
        $booking = BookingService::make()->find((int)$payment['booking_id']);
        $completed = PaymentService::make()->findById($id);

        if ($booking && $completed) {
            NotificationService::make()->notifyPaymentReceived($booking, $completed);
            NotificationService::make()->notifyAdminPaymentReceived($booking, $completed);
        }

        if (wants_json()) {
            json_out([
                'ok' => true,
                'message' => 'Manual M-Pesa payment verified and booking confirmed.',
                'paymentStatus' => 'completed',
                'bookingStatus' => 'confirmed',
            ]);
        }
        flash('success', 'Manual M-Pesa payment verified and booking confirmed.');
        redirect($returnTo ?? ('admin/bookings/' . (int)$payment['booking_id']));
    }

    public function rejectManualPayment(int $id): void
    {
        Auth::requirePermission('bookings.manage');

        if (!verify_csrf()) {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Session expired. Please refresh the page and try again.'], 419);
            flash('error', 'Session expired.');
            redirect('admin/bookings');
        }

        $returnTo = ($_POST['return'] ?? '') === 'payments' ? 'admin/payments' : null;

        $payment = PaymentService::make()->findById($id);
        if (!$payment || $payment['payment_method'] !== 'manual') {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Manual payment not found.'], 404);
            flash('error', 'Manual payment not found.');
            redirect($returnTo ?? 'admin/bookings');
        }

        PaymentService::make()->rejectManual($id);
        AuditService::make()->log('payment.manual_rejected', 'Manual M-Pesa payment rejected.', (int)$payment['booking_id'], 'payment', $id, ['receipt' => $payment['mpesa_receipt_number'] ?? null]);

        if (wants_json()) {
            json_out([
                'ok' => true,
                'message' => 'Manual payment marked as rejected.',
                'paymentStatus' => 'failed',
            ]);
        }
        flash('success', 'Manual payment marked as rejected.');
        redirect($returnTo ?? ('admin/bookings/' . (int)$payment['booking_id']));
    }

    /**
     * Ask Daraja for the real ending of an STK prompt and apply it: used
     * when the callback never arrived (or an earlier check misread an
     * interim answer) so a stuck row is fixed from the payments list
     * instead of the database.
     */
    public function recheckStkPayment(int $id): void
    {
        Auth::requirePermission('bookings.manage');

        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/payments');
        }

        $paymentService = PaymentService::make();
        $payment = $paymentService->findById($id);

        if (!$payment || ($payment['payment_method'] ?? '') !== 'stk') {
            flash('error', 'STK payment not found.');
            redirect('admin/payments');
        }
        if (empty($payment['checkout_request_id'])) {
            flash('error', 'This prompt has no CheckoutRequestID, so M-Pesa cannot be queried for it.');
            redirect('admin/payments');
        }

        $isPayHero = ($payment['gateway'] ?? '') === 'payhero';
        try {
            $result = $isPayHero
                ? (new PayHeroService())->queryStatus((string)$payment['checkout_request_id'])
                : (new MpesaService())->stkQuery((string)$payment['checkout_request_id']);
        } catch (Throwable $e) {
            error_log('[MPESA ADMIN RECHECK] ' . $e->getMessage());
            flash('error', 'Could not reach M-Pesa: ' . mb_substr($e->getMessage(), 0, 200));
            redirect('admin/payments');
        }

        $applied = $isPayHero
            ? $paymentService->applyPayHeroQueryResult($payment, $result)
            : $paymentService->applyDarajaQueryResult($payment, $result);
        if ($applied) {
            $paymentService->afterCompleted((int)$payment['id']);
            AuditService::make()->log('payment.stk_rechecked', 'STK payment confirmed by M-Pesa recheck.', (int)$payment['booking_id'], 'payment', $id, ['amount' => $payment['amount']]);
            flash('success', 'M-Pesa confirms this payment is complete; it is now marked paid.');
        } elseif ($result['state'] === 'completed') {
            flash('success', 'M-Pesa confirms this payment is complete.');
        } elseif ($result['state'] === 'failed') {
            flash('error', 'M-Pesa reports this prompt did not complete: ' . ($result['result_desc'] ?: 'no details'));
        } else {
            flash('success', 'M-Pesa still shows this prompt open; nothing changed.');
        }
        redirect('admin/payments');
    }

    /**
     * Fill in the M-Pesa receipt number on a completed STK payment whose
     * callback never arrived (stkquery confirms payments but carries no
     * receipt). Only fills an empty receipt, never overwrites one.
     */
    public function addPaymentReceipt(int $id): void
    {
        Auth::requirePermission('bookings.manage');

        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/payments');
        }

        $payment = PaymentService::make()->findById($id);
        if (!$payment) {
            flash('error', 'Payment not found.');
            redirect('admin/payments');
        }

        $receipt = strtoupper(trim((string)($_POST['receipt'] ?? '')));
        if (!preg_match('/^[A-Z0-9]{6,30}$/', $receipt)) {
            flash('error', 'Enter the M-Pesa receipt code from the confirmation SMS, e.g. SLX1AB2C3D.');
            redirect('admin/payments');
        }

        if (!PaymentService::make()->backfillReceipt($id, $receipt)) {
            flash('error', 'Receipt could not be saved; it only fills a completed payment that has none yet.');
            redirect('admin/payments');
        }

        AuditService::make()->log('payment.receipt_added', 'M-Pesa receipt number recorded manually.', (int)$payment['booking_id'], 'payment', $id, ['receipt' => $receipt]);
        flash('success', 'Receipt number ' . $receipt . ' saved.');
        redirect('admin/payments');
    }

    /**
     * Push a booking's return date later — the customer wants to keep the
     * car longer. Blocks the change if it would run into the next booking
     * for that car (respecting the same turnaround buffer used at booking
     * time) so staff can't accidentally create a real double-booking by
     * extending a rental into a slot someone else already paid a deposit
     * for.
     */
    public function extendBooking(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if (!verify_csrf()) {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Session expired. Please refresh the page and try again.'], 419);
            flash('error', 'Session expired.');
            redirect('admin/bookings/' . $id);
        }

        $booking = BookingService::make()->find($id);
        if (!$booking) {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Booking not found.'], 404);
            flash('error', 'Booking not found.');
            redirect('admin/bookings');
        }

        $newReturnRaw = trim($_POST['new_return_date'] ?? '');
        if ($newReturnRaw === '') {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Enter the new return date and time.'], 422);
            flash('error', 'Enter the new return date and time.');
            redirect('admin/bookings/' . $id);
        }

        $car = CarService::make()->find((int)$booking['car_id']);
        if (!$car) {
            if (wants_json()) json_out(['ok'=>false,'message'=>'The vehicle for this booking could not be found.'], 404);
            flash('error', 'The vehicle for this booking could not be found.');
            redirect('admin/bookings/' . $id);
        }

        try {
            $newReturn = new DateTime($newReturnRaw);
            $chauffeurFee = $booking['driver_option'] === 'with_driver'
                ? CarService::make()->effectiveChauffeurFee($car)
                : 0.0;

            $conflictRef = BookingService::make()->extendBooking(
                $id,
                $newReturn->format('Y-m-d H:i:s'),
                (float)$car['price_per_day'],
                $chauffeurFee
            );

            if ($conflictRef !== null) {
                $message = "Can't extend — that would overlap booking {$conflictRef} for this vehicle. Move the other booking, choose a different car, or pick an earlier return date.";
                if (wants_json()) json_out(['ok'=>false,'message'=>$message,'conflictRef'=>$conflictRef], 409);
                flash('error', $message);
                redirect('admin/bookings/' . $id);
            }

            AuditService::make()->log('booking.extended', 'Rental return date extended to '.$newReturn->format('d M Y, H:i').'.', $id, 'booking', $id, ['old_return' => $booking['return_date'], 'new_return' => $newReturn->format('Y-m-d H:i:s')]);
            $updated = BookingService::make()->find($id);
            if ($updated) {
                $completedPayment = PaymentService::make()->latestCompletedForBooking($id);
                $amountPaid = $completedPayment ? (float)$completedPayment['amount'] : 0.0;
                NotificationService::make()->notifyBookingExtended($updated, $booking['return_date'], $amountPaid);
            }

            $message = 'Booking extended to ' . $newReturn->format('d M Y, H:i') . '. The customer has been notified of the new date and price.';
            if (($booking['quote_status'] ?? 'none') !== 'none') {
                $message = 'Booking extended to ' . $newReturn->format('d M Y, H:i') . '. This is a quoted booking: the price was extended proportionally at the original daily rate, so revise the quote if the extra days should be priced differently.';
            }
            if (wants_json()) {
                json_out([
                    'ok' => true,
                    'message' => $message,
                    'newReturnDate' => $newReturn->format('d M Y, H:i'),
                    'totalPrice' => $updated ? money($updated['total_price']) : null,
                ]);
            }
            flash('success', $message);
        } catch (Throwable $e) {
            $message = $e->getMessage() ?: 'Could not extend this booking.';
            if (wants_json()) json_out(['ok'=>false,'message'=>$message], 422);
            flash('error', $message);
        }

        redirect('admin/bookings/' . $id);
    }

    /**
     * Live, read-only pre-check used by the "Extend Rental" form: as staff
     * pick a new return date, this tells them immediately whether it
     * overlaps another booking for the same vehicle — before they submit
     * and hit the same guard as a full-page error. Never writes anything.
     */
    public function extendCheck(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $booking = BookingService::make()->find($id);
        if (!$booking) {
            json_out(['ok'=>false,'message'=>'Booking not found.'], 404);
        }

        $newReturnRaw = trim((string)($_GET['new_return_date'] ?? ''));
        if ($newReturnRaw === '') {
            json_out(['ok'=>true,'conflict'=>false]);
        }

        try {
            $newReturn = new DateTime($newReturnRaw);
        } catch (Throwable) {
            json_out(['ok'=>false,'message'=>'Please choose a valid date and time.'], 422);
        }

        $currentReturn = new DateTime($booking['return_date']);
        if ($newReturn <= $currentReturn) {
            json_out(['ok'=>true,'conflict'=>false,'warning'=>'The new return date must be later than the current return date.']);
        }

        $conflictRef = BookingService::make()->conflictingBookingRef(
            (int)$booking['car_id'],
            $booking['pickup_date'],
            $newReturn->format('Y-m-d H:i:s'),
            $id
        );

        json_out([
            'ok' => true,
            'conflict' => $conflictRef !== null,
            'conflictRef' => $conflictRef,
            'message' => $conflictRef !== null
                ? "This overlaps booking {$conflictRef} for this vehicle — the extension will be blocked. Pick an earlier date or move the other booking first."
                : 'No conflict — this vehicle is free through the new return date.',
        ]);
    }

    public function setBookingQuote(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/bookings/' . $id);
        }

        $service = BookingService::make();
        $booking = $service->find($id);
        if (!$booking) {
            flash('error', 'Booking not found.');
            redirect('admin/bookings');
        }

        $amount = round((float) ($_POST['quote_total'] ?? 0), 2);
        if ($amount <= 0) {
            flash('error', 'Enter the total quoted price for this booking.');
            redirect('admin/bookings/' . $id);
        }
        if ((float) PaymentService::make()->completedTotalForBooking($id) > $amount) {
            flash('error', 'The quote cannot be lower than what the customer has already paid.');
            redirect('admin/bookings/' . $id);
        }

        if (!$service->setQuote($id, $amount)) {
            flash('error', 'This booking is not a quote request, or it can no longer be re-priced.');
            redirect('admin/bookings/' . $id);
        }

        AuditService::make()->log('booking.quoted', 'Quote price set on booking.', $id, 'booking', $id, [
            'booking_ref' => $booking['booking_ref'],
            'previous_total' => (float) $booking['total_price'],
            'quote_total' => $amount,
        ]);

        if (!empty($_POST['notify_customer'])) {
            $updated = $service->find($id);
            if ($updated) {
                // Fresh private link so the customer can open the booking and pay.
                // The original link from the confirmation page keeps working.
                $updated['public_url'] = $service->issueFollowupLink($updated);
                NotificationService::make()->notifyQuoteReady($updated);
            }
        }

        flash('success', 'Quote of ' . money($amount) . ' saved. The customer can now pay the deposit.');
        redirect('admin/bookings/' . $id);
    }

    public function updateBookingStatus(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if (!verify_csrf()) {
            if (wants_json()) json_out(['ok'=>false,'message'=>'Session expired. Please refresh the page and try again.'], 419);
            flash('error','Session expired.');
            redirect('admin/bookings');
        }

        $newStatus=$_POST['status']??'';
        $booking=BookingService::make()->find($id);
        if(!$booking){
            if (wants_json()) json_out(['ok'=>false,'message'=>'Booking not found.'], 404);
            flash('error','Booking not found.');
            redirect('admin/bookings');
        }

        $allowed=[
            'pending'=>['confirmed','cancelled'],
            'confirmed'=>['cancelled'],
            'ongoing'=>[],
            'completed'=>[],
            'cancelled'=>[],
        ];

        if($newStatus==='confirmed' && booking_quote_pending($booking)){
            $message = 'Set the quote price on this booking before confirming it.';
            if (wants_json()) json_out(['ok'=>false,'message'=>$message], 422);
            flash('error',$message);
            redirect('admin/bookings/'.$id);
        }

        if(!in_array($newStatus,$allowed[$booking['status']]??[],true)){
            $message = 'That status transition is not allowed. Use the rental handover screen for vehicle checkout and return.';
            if (wants_json()) json_out(['ok'=>false,'message'=>$message], 422);
            flash('error',$message);
            redirect('admin/bookings/'.$id);
        }

        BookingService::make()->updateStatus($id,$newStatus);
        AuditService::make()->log('booking.status_changed', 'Booking status changed to '.ucfirst($newStatus).'.', $id, 'booking', $id, ['status' => $newStatus]);
        $booking=BookingService::make()->find($id);
        if($booking) NotificationService::make()->notifyBookingStatusChanged($booking,$newStatus);

        if (wants_json()) {
            json_out([
                'ok' => true,
                'message' => 'Booking status updated and customer notified.',
                'status' => $newStatus,
                'statusLabel' => ucfirst($newStatus),
            ]);
        }
        flash('success','Booking status updated and customer notified.');
        redirect('admin/bookings/'.$id);
    }


    // ---------------------------------------------------------------
    // Activity / operations audit
    // ---------------------------------------------------------------
    public function activity(): void
    {
        Auth::requirePermission('bookings.view');
        view('admin/activity', [
            'seo' => ['title' => 'Activity | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'logs' => AuditService::make()->recent(100),
        ]);
    }

    // ---------------------------------------------------------------
    // Messages
    // ---------------------------------------------------------------
    public function messages(): void
    {
        Auth::requirePermission('messages.view');
        view('admin/messages', [
            'seo'      => ['title' => 'Messages | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'messages' => ContactService::make()->all(),
        ]);
    }

    public function replyMessage(int $id): void
    {
        Auth::requirePermission('messages.view');

        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/messages');
        }

        $replyText = trim($_POST['reply'] ?? '');
        if ($replyText === '') {
            flash('error', 'Please write a reply before sending.');
            redirect('admin/messages');
        }

        $contactService = ContactService::make();
        $message = $contactService->find($id);

        if (!$message) {
            flash('error', 'Message not found.');
            redirect('admin/messages');
        }

        try {
            NotificationService::make()->sendMessageReply($message, $replyText);
            $contactService->markReplied($id, $replyText, Auth::id());
            flash('success', 'Reply sent to ' . $message['email'] . '.');
        } catch (Throwable $e) {
            error_log('[ADMIN REPLY ERROR] ' . $e->getMessage());
            flash('error', 'Could not send the reply email: ' . $e->getMessage());
        }

        redirect('admin/messages');
    }

    // ---------------------------------------------------------------
    // Car categories
    // ---------------------------------------------------------------
    public function categories(): void
    {
        Auth::requirePermission('cars.manage');
        $carService = CarService::make();

        view('admin/categories', [
            'seo'        => ['title' => 'Categories | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'categories' => $carService->allCategories(),
            'carCounts'  => $carService->categoryCarCounts(),
        ]);
    }

    public function categoryForm(?int $id = null): void
    {
        Auth::requirePermission('cars.manage');
        $category = $id ? CarService::make()->findCategory($id) : null;

        if ($id && !$category) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        view('admin/category-form', [
            'seo'      => ['title' => ($id ? 'Edit' : 'Add') . ' Category | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'category' => $category,
        ]);
    }

    public function saveCategory(): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/categories');
        }

        $carService = CarService::make();
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $data = $_POST;

        if (trim($data['name'] ?? '') === '') {
            flash('error', 'Category name is required.');
            redirect($id ? 'admin/categories/' . $id . '/edit' : 'admin/categories/new');
        }

        if ($id) {
            $carService->updateCategory($id, $data);
            flash('success', 'Category updated successfully.');
        } else {
            $carService->createCategory($data);
            flash('success', 'Category added successfully.');
        }

        redirect('admin/categories');
    }

    public function deleteCategory(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/categories');
        }
        CarService::make()->deleteCategory($id);
        flash('success', 'Category removed. Any cars in it are now uncategorized.');
        redirect('admin/categories');
    }

    // ---------------------------------------------------------------
    // Chauffeur rates (per-location "with driver" pricing)
    // ---------------------------------------------------------------
    public function chauffeurRates(): void
    {
        Auth::requirePermission('cars.manage');
        view('admin/chauffeur-rates', [
            'seo'   => ['title' => 'Chauffeur Rates | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'rates' => CarService::make()->chauffeurRates(),
        ]);
    }

    public function chauffeurRateForm(?int $id = null): void
    {
        Auth::requirePermission('cars.manage');
        $rate = $id ? CarService::make()->findChauffeurRate($id) : null;

        if ($id && !$rate) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        view('admin/chauffeur-rate-form', [
            'seo'  => ['title' => ($id ? 'Edit' : 'Add') . ' Chauffeur Rate | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'rate' => $rate,
        ]);
    }

    public function saveChauffeurRate(): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/chauffeur-rates');
        }

        $carService = CarService::make();
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $location = trim($_POST['location'] ?? '');
        $rate = (float) ($_POST['rate_per_day'] ?? 0);

        if ($location === '' || $rate <= 0) {
            flash('error', 'Location and a rate greater than zero are required.');
            redirect($id ? 'admin/chauffeur-rates/' . $id . '/edit' : 'admin/chauffeur-rates/new');
        }

        if ($id) {
            $carService->updateChauffeurRate($id, $location, $rate);
            flash('success', 'Chauffeur rate updated successfully.');
        } else {
            $carService->createChauffeurRate($location, $rate);
            flash('success', 'Chauffeur rate added successfully.');
        }

        redirect('admin/chauffeur-rates');
    }

    public function deleteChauffeurRate(int $id): void
    {
        Auth::requirePermission('cars.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/chauffeur-rates');
        }
        CarService::make()->deleteChauffeurRate($id);
        flash('success', 'Chauffeur rate removed. Cars in that location will fall back to the sitewide default.');
        redirect('admin/chauffeur-rates');
    }

    // ---------------------------------------------------------------
    // Testimonials
    // ---------------------------------------------------------------
    public function testimonials(): void
    {
        Auth::requirePermission('settings.manage');
        view('admin/testimonials', [
            'seo'          => ['title' => 'Testimonials | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'testimonials' => SettingsService::make()->allTestimonials(),
        ]);
    }

    public function testimonialForm(?int $id = null): void
    {
        Auth::requirePermission('settings.manage');
        $testimonial = $id ? SettingsService::make()->findTestimonial($id) : null;

        if ($id && !$testimonial) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        view('admin/testimonial-form', [
            'seo'         => ['title' => ($id ? 'Edit' : 'Add') . ' Testimonial | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'testimonial' => $testimonial,
        ]);
    }

    public function saveTestimonial(): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/testimonials');
        }

        $settingsService = SettingsService::make();
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $data = $_POST;

        if (trim($data['client_name'] ?? '') === '' || trim($data['message'] ?? '') === '') {
            flash('error', 'Client name and message are required.');
            redirect($id ? 'admin/testimonials/' . $id . '/edit' : 'admin/testimonials/new');
        }

        if ($id) {
            $settingsService->updateTestimonial($id, $data);
            flash('success', 'Testimonial updated successfully.');
        } else {
            $settingsService->createTestimonial($data);
            flash('success', 'Testimonial added successfully.');
        }

        redirect('admin/testimonials');
    }

    public function deleteTestimonial(int $id): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/testimonials');
        }
        SettingsService::make()->deleteTestimonial($id);
        flash('success', 'Testimonial removed.');
        redirect('admin/testimonials');
    }

    // ---------------------------------------------------------------
    // Settings (general + SEO)
    // ---------------------------------------------------------------
    public function settings(): void
    {
        Auth::requirePermission('settings.manage');
        $settingsService = SettingsService::make();

        view('admin/settings', [
            'seo'                => ['title' => 'Settings | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'],
            'general'            => $settingsService->group('general'),
            'seoItems'           => $settingsService->group('seo'),
            'legalItems'         => $settingsService->group('legal'),
            'notificationItems'  => $settingsService->group('notifications'),
            'websiteItems'       => $settingsService->group('website'),
        ]);
    }

    /** Settings tab that holds a settings group, so a save returns to the same tab. */
    private static function settingsTabFor(string $group): string
    {
        return match ($group) {
            'website', 'seo'         => 'website',
            'payments', 'pricing', 'mpesa' => 'payments',
            'booking'                => 'rentals',
            'notifications'          => 'notifications',
            'legal', 'rental'        => 'rentals',
            'analytics', 'reviews', 'meta_pixel' => 'integrations',
            default                  => 'general',
        };
    }

    /** Streams a customer's uploaded ID / licence to staff who can view bookings. */
    public function downloadBookingDocument(int $id): void
    {
        Auth::requirePermission('bookings.view');
        $service = BookingDocumentService::make();
        $doc = $service->find($id);
        $path = $doc ? $service->pathFor($doc) : null;
        if (!$doc || !$path) {
            http_response_code(404);
            echo 'Document not found.';
            return;
        }
        AuditService::make()->log('booking.document.viewed', 'Staff opened the customer ' . (BookingDocumentService::TYPES[$doc['doc_type']] ?? 'document') . '.', (int) $doc['booking_id'], 'booking_document', $id);
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        header('Content-Type: ' . $doc['mime_type']);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="booking-' . (int) $doc['booking_id'] . '-' . $doc['doc_type'] . '.' . $ext . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        readfile($path);
        exit;
    }

    public function deleteBookingDocument(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        $service = BookingDocumentService::make();
        $doc = $service->find($id);
        $bookingId = $doc ? (int) $doc['booking_id'] : 0;
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect($bookingId ? 'admin/bookings/' . $bookingId : 'admin/bookings');
        }
        if ($doc) {
            $service->delete($id);
            AuditService::make()->log('booking.document.deleted', 'Customer document deleted.', $bookingId, 'booking', $bookingId);
            flash('success', 'Document deleted.');
        }
        redirect($bookingId ? 'admin/bookings/' . $bookingId : 'admin/bookings');
    }

    /** Sends the review request email/SMS for a completed booking now (once per booking). */
    public function sendReviewRequest(int $id): void
    {
        Auth::requirePermission('bookings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/bookings/' . $id);
        }
        $booking = BookingService::make()->find($id);
        if (!$booking || $booking['status'] !== 'completed') {
            flash('error', 'Review requests can only be sent for completed rentals.');
            redirect('admin/bookings/' . $id);
        }
        $links = ReviewService::make()->reviewLinks();
        if (($links['google'] ?: $links['tripadvisor']) === '') {
            flash('error', 'Add your Google Review URL or Place ID in Settings → Analytics & Reviews first.');
            redirect('admin/bookings/' . $id);
        }
        $notifications = NotificationService::make();
        if ($notifications->hasSent($id, 'review_request_direct')) {
            flash('success', 'A review request was already sent for this booking.');
            redirect('admin/bookings/' . $id);
        }
        $notifications->notifyReviewRequestDirect($booking);
        $sent = $notifications->hasSent($id, 'review_request_direct');
        AuditService::make()->log('review.request.sent', 'Review request sent to the customer.', $id, 'booking', $id);
        flash($sent ? 'success' : 'error', $sent ? 'Review request sent to the customer.' : 'The review request could not be delivered. Check the email and SMS settings.');
        redirect('admin/bookings/' . $id);
    }

    /** Sends one sample admin alert so the WhatsApp setup can be checked without a real booking. */
    /** Owner confirms Search Console is verified outside the site (DNS / HTML file). */
    public function markSearchConsoleVerified(): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/dashboard');
        }
        SettingsService::make()->saveGroup('seo', ['search_console_verified' => '1']);
        AuditService::make()->log('seo.search_console_verified', 'Marked Google Search Console as verified (outside the site).', null, 'settings', null);
        flash('success', 'Noted: Google Search Console is verified.');
        redirect('admin/dashboard');
    }

    /** Send a test alert to every team email, SMS number and the Telegram group. */
    public function testAlerts(): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/settings#notifications');
        }
        $results = (new NotificationService())->sendAdminTest();
        if ($results === []) {
            flash('error', 'Nothing to test: add team emails, SMS numbers or enable Telegram, then save.');
            redirect('admin/settings#notifications');
        }
        $ok = array_filter($results, static fn(array $r): bool => $r['ok']);
        $lines = array_map(static fn(array $r): string => ($r['ok'] ? '✓ ' : '✗ ') . $r['channel'] . ' ' . $r['to'] . ($r['ok'] ? '' : ' — ' . $r['detail']), $results);
        AuditService::make()->log('alerts.test.sent', 'Admin sent a team test alert.', null, 'settings', null, ['results' => count($results), 'ok' => count($ok)]);
        flash(count($ok) === count($results) ? 'success' : 'error', 'Test alert: ' . implode(' | ', $lines));
        redirect('admin/settings#notifications');
    }

    public function testWhatsApp(): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/settings#notifications');
        }
        $to = (string) setting('notifications', 'admin_whatsapp_phone', '');
        if ($to === '') {
            flash('error', 'Add an Admin WhatsApp phone and save before sending a test.');
            redirect('admin/settings#notifications');
        }
        $whatsapp = new WhatsAppService();
        try {
            if ($whatsapp->provider() === 'cloud_api') {
                $template = trim((string) setting('notifications', 'whatsapp_template_admin_new_booking', 'admin_new_booking'));
                $whatsapp->sendTemplate($to, $template, ['TEST-0000', 'Test Customer', 'Test car', money(1000)]);
                $how = "the \"{$template}\" template (" . WhatsAppService::templateLanguage() . ')';
            } else {
                $whatsapp->send($to, '✅ Test alert from ' . setting('general', 'site_name', 'Big Kahuna Car Hire') . '. WhatsApp booking alerts are working.');
                $how = 'CallMeBot';
            }
            AuditService::make()->log('whatsapp.test.sent', 'Admin sent a WhatsApp test alert.', null, 'settings', null, ['provider' => $whatsapp->provider()]);
            flash('success', 'Test WhatsApp sent to ' . $to . ' using ' . $how . '. Check that phone.');
        } catch (Throwable $e) {
            error_log('[WHATSAPP TEST] ' . $e->getMessage());
            flash('error', 'Test WhatsApp failed: ' . $e->getMessage());
        }
        redirect('admin/settings#notifications');
    }

    public function saveSettings(): void
    {
        Auth::requirePermission('settings.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired.');
            redirect('admin/settings');
        }

        $group = $_POST['group'] ?? 'general';
        $values = $_POST['settings'] ?? [];
        unset($values['csrf_token']);

        if ($group === 'analytics') {
            $rawId = (string) ($values['ga4_measurement_id'] ?? '');
            // Copying from Google Analytics often brings invisible characters
            // (non-breaking spaces, zero-width spaces). Strip every kind of
            // whitespace, then pull the G- ID out, so pasting the ID, the
            // gtag.js URL or the whole Google tag snippet all work.
            $cleanId = strtoupper((string) preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $rawId));
            if (preg_match('/G-[A-Z0-9]{4,20}/', $cleanId, $m)) {
                $cleanId = $m[0];
            }
            $values = [
                'analytics_enabled'          => ($values['analytics_enabled'] ?? '0') === '1' ? '1' : '0',
                'ga4_measurement_id'         => $cleanId,
                'analytics_consent_required' => ($values['analytics_consent_required'] ?? '1') === '0' ? '0' : '1',
            ];
            $error = null;
            if ($cleanId !== '' && !preg_match('/^G-[A-Z0-9]{4,20}$/', $cleanId)) {
                $error = ctype_digit($cleanId)
                    ? 'That is the Stream ID. Use the Measurement ID instead: in Google Analytics go to Admin → Data streams → your website stream, and copy the ID that starts with G-.'
                    : 'That does not look like a GA4 Measurement ID. It should start with G- (for example G-AB12CD34EF).';
            } elseif ($values['analytics_enabled'] === '1' && $cleanId === '') {
                $error = 'Add your Measurement ID before enabling Google Analytics.';
            }
            if ($error !== null) {
                // Keep what was typed so it isn't lost when the page reloads.
                $_SESSION['old_analytics'] = $values + ['ga4_measurement_id_raw' => trim($rawId)];
                flash('error', $error);
                redirect('admin/settings#integrations');
            }
        }

        if ($group === 'meta_pixel') {
            $raw = (string) ($values['pixel_code'] ?? '');
            $pixelId = meta_pixel_id_from_input($raw);
            $enabled = ($values['enabled'] ?? '0') === '1' ? '1' : '0';
            $error = null;
            if (trim($raw) !== '' && $pixelId === '') {
                $error = 'No Pixel ID found in what you pasted. Paste the whole Pixel code from Meta Events Manager, or just the Pixel ID (a long number, e.g. 974987068803765).';
            } elseif ($enabled === '1' && $pixelId === '') {
                $error = 'Add your Pixel code or Pixel ID before enabling the Meta Pixel.';
            }
            if ($error !== null) {
                $_SESSION['old_meta_pixel'] = ['enabled' => $enabled, 'pixel_code' => $raw];
                flash('error', $error);
                redirect('admin/settings#integrations');
            }
            $values = ['enabled' => $enabled, 'pixel_id' => $pixelId];
        }

        $warning = null;
        if ($group === 'pricing') {
            $clean = [];
            foreach (['long_rental_enabled', 'promo_codes_enabled'] as $flag) {
                $clean[$flag] = ($values[$flag] ?? '0') === '1' ? '1' : '0';
            }
            foreach (['weekly', 'monthly'] as $tier) {
                $clean[$tier . '_min_days'] = (string) max(2, min(365, (int) ($values[$tier . '_min_days'] ?? 7)));
                $clean[$tier . '_discount_percent'] = (string) max(0, min(90, round((float) ($values[$tier . '_discount_percent'] ?? 0), 2)));
            }
            if ((float) $clean['weekly_discount_percent'] > 0 && (float) $clean['monthly_discount_percent'] > 0
                && (int) $clean['monthly_min_days'] <= (int) $clean['weekly_min_days']) {
                flash('error', 'The monthly rate must start at more days than the weekly rate.');
                redirect('admin/settings#payments');
            }
            $values = $clean;
        }
        if ($group === 'payments') {
            $provider = (string)($values['stk_provider'] ?? 'auto');
            if (!in_array($provider, ['auto', 'kopokopo', 'daraja', 'payhero'], true)) {
                $provider = 'auto';
            }
            $values = [
                'enabled' => ($values['enabled'] ?? '0') === '1' ? '1' : '0',
                'deposit_percentage' => (string) max(1, min(100, (int) ($values['deposit_percentage'] ?? 30))),
                'checkout_description' => mb_substr(trim((string) ($values['checkout_description'] ?? '')), 0, 300),
                'stk_provider' => $provider,
            ];
            if ($values['enabled'] === '1') {
                $darajaReady = MPESA_CONSUMER_KEY !== '' && MPESA_CONSUMER_SECRET !== ''
                    && MPESA_PASSKEY !== '' && MPESA_SHORTCODE !== '';
                $k2Ready = KopoKopoService::configured();
                $payHeroReady = PayHeroService::configured();
                $works = match ($provider) {
                    'kopokopo' => $k2Ready,
                    'daraja'   => $darajaReady,
                    'payhero'  => $payHeroReady,
                    default    => $k2Ready || $darajaReady || $payHeroReady,
                };
                if (!$works) {
                    $warning = match ($provider) {
                        'kopokopo' => 'Saved, but M-Pesa prompts will not work yet: add the KOPOKOPO_* keys to .env.',
                        'daraja'   => 'Saved, but M-Pesa prompts will not work yet: add the MPESA_* Daraja keys to .env.',
                        'payhero'  => 'Saved, but M-Pesa prompts will not work yet: add the PAYHERO_* keys to .env.',
                        default    => 'Saved, but M-Pesa prompts will not work yet: add the KOPOKOPO_*, MPESA_* Daraja or PAYHERO_* keys to .env.',
                    };
                }
            }
        }
        if ($group === 'seo' && isset($values['google_site_verification'])) {
            // Accept the bare code or the whole tag Google shows:
            // <meta name="google-site-verification" content="CODE" />
            $gsv = trim((string) $values['google_site_verification']);
            if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $gsv, $m)) $gsv = $m[1];
            $values['google_site_verification'] = preg_replace('/[^A-Za-z0-9_\-]/', '', $gsv) ?? '';
        }
        if ($group === 'mpesa') {
            $clean = [];
            // The Daraja STK form posts only stk_enabled; turning it on flips
            // both gates the runtime checks (mpesa.enabled + mpesa.stk_enabled).
            if (isset($values['stk_enabled'])) {
                $on = $values['stk_enabled'] === '1' ? '1' : '0';
                $clean['enabled'] = $on;
                $clean['stk_enabled'] = $on;
                if ($on === '1' && (MPESA_CONSUMER_KEY === '' || MPESA_CONSUMER_SECRET === ''
                    || MPESA_PASSKEY === '' || MPESA_SHORTCODE === '')) {
                    $warning = 'Saved, but the Daraja STK prompt stays hidden until MPESA_CONSUMER_KEY, MPESA_CONSUMER_SECRET, MPESA_SHORTCODE and MPESA_PASSKEY are set in .env.';
                }
            }
            // The manual form posts manual_type; skip it entirely for the
            // Daraja form so saving one never resets the other.
            if (isset($values['manual_type'])) {
                $type = (string)$values['manual_type'];
                if (!in_array($type, ['till', 'paybill', 'phone'], true)) $type = 'phone';
                $number = preg_replace('/\D+/', '', (string)($values['manual_recipient_phone'] ?? '')) ?? '';
                if ($type === 'phone' && $number !== '') {
                    $number = (new MpesaService())->normalizePhone($number);
                    if (!preg_match('/^254(?:7|1)\d{8}$/', $number)) {
                        flash('error', 'Enter a valid Safaricom phone number, e.g. 0712345678.');
                        redirect('admin/settings#payments');
                    }
                } elseif ($number !== '' && !preg_match('/^\d{5,7}$/', $number)) {
                    flash('error', 'Till and Paybill numbers are 5 to 7 digits.');
                    redirect('admin/settings#payments');
                }
                $clean += [
                    'manual_enabled' => ($values['manual_enabled'] ?? '0') === '1' ? '1' : '0',
                    'manual_type' => $type,
                    'manual_recipient_phone' => $number,
                    'manual_account' => mb_substr(preg_replace('/[^A-Za-z0-9 -]/', '', (string)($values['manual_account'] ?? '')) ?? '', 0, 20),
                    'manual_recipient_name' => mb_substr(trim(strip_tags((string)($values['manual_recipient_name'] ?? ''))), 0, 80),
                ];
                if ($clean['manual_enabled'] === '1' && $number === '') {
                    $warning = 'Saved, but manual M-Pesa stays hidden until you add your Till, Paybill or phone number.';
                }
            }
            $values = $clean;
        }
        if ($group === 'booking') {
            $values = [
                'documents_upload_enabled' => ($values['documents_upload_enabled'] ?? '0') === '1' ? '1' : '0',
                'documents_required' => ($values['documents_required'] ?? '0') === '1' ? '1' : '0',
                'car_calendar_enabled' => ($values['car_calendar_enabled'] ?? '0') === '1' ? '1' : '0',
            ];
        }
        if ($group === 'notifications' && isset($values['unfinished_followup_minutes'])) {
            $values['unfinished_followup_minutes'] = (string) max(15, min(1440, (int) $values['unfinished_followup_minutes']));
        }
        if ($group === 'reviews' && isset($values['review_request_delay_hours'])) {
            $values['review_request_delay_hours'] = (string) max(1, min(168, (int) $values['review_request_delay_hours']));
        }
        if ($group === 'notifications') {
            $errors = [];
            foreach ($values as $key => $value) {
                $values[$key] = trim((string) $value);
            }
            if (isset($values['admin_notification_email'])) {
                $emails = array_values(array_filter(preg_split('/[\s,;]+/', $values['admin_notification_email']) ?: []));
                $bad = array_filter($emails, static fn(string $e): bool => !filter_var($e, FILTER_VALIDATE_EMAIL));
                if ($bad) $errors[] = 'Not a valid email: ' . implode(', ', $bad) . '.';
                $values['admin_notification_email'] = implode(', ', array_unique(array_map('strtolower', $emails)));
            }
            if (isset($values['admin_notification_phone'])) {
                $phones = [];
                foreach (array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $values['admin_notification_phone']) ?: [])) as $p) {
                    $n = (new MpesaService())->normalizePhone($p);
                    if (!preg_match('/^254[17]\d{8}$/', $n)) { $errors[] = 'Not a valid Kenyan number: ' . $p . '.'; continue; }
                    $phones[] = $n;
                }
                $values['admin_notification_phone'] = implode(', ', array_unique($phones));
            }
            if (isset($values['telegram_chat_id']) && $values['telegram_chat_id'] !== '' && !preg_match('/^(-?\d{5,20}|@[A-Za-z0-9_]{5,32})$/', $values['telegram_chat_id'])) {
                $errors[] = 'Telegram chat ID should be a number like -1001234567890.';
            }
            foreach (['telegram_enabled', 'unfinished_followup_enabled', 'email_enabled', 'sms_enabled', 'whatsapp_enabled', 'whatsapp_customer_enabled', 'whatsapp_payment_due_enabled', 'whatsapp_return_reminders_enabled', 'whatsapp_post_rental_enabled'] as $flag) {
                if (isset($values[$flag])) $values[$flag] = $values[$flag] === '1' ? '1' : '0';
            }
            if (isset($values['whatsapp_provider']) && !in_array($values['whatsapp_provider'], ['cloud_api', 'callmebot'], true)) {
                $values['whatsapp_provider'] = 'callmebot';
            }
            if (($values['admin_whatsapp_phone'] ?? '') !== '') {
                $phone = (new MpesaService())->normalizePhone($values['admin_whatsapp_phone']);
                if (!preg_match('/^\d{10,15}$/', $phone)) $errors[] = 'Admin WhatsApp phone is not a valid number. Use the format 2547XXXXXXXX.';
                else $values['admin_whatsapp_phone'] = $phone;
            }
            if (isset($values['whatsapp_template_language']) && !WhatsAppService::isValidLanguage($values['whatsapp_template_language'])) {
                $errors[] = 'Template language must be a code such as en, en_US or en_GB, exactly as shown on the template in Meta.';
            }
            foreach ($values as $key => $value) {
                if (str_starts_with($key, 'whatsapp_template_') && $key !== 'whatsapp_template_language' && $value !== '' && !WhatsAppService::isValidTemplateName($value)) {
                    $errors[] = "Template name \"{$value}\" is not valid. Use lowercase letters, numbers and underscores, exactly as named in Meta.";
                }
            }
            if ($errors) {
                flash('error', implode(' ', $errors));
                redirect('admin/settings#' . self::settingsTabFor($group));
            }
            $whatsapp = new WhatsAppService();
            if (($values['whatsapp_enabled'] ?? '0') === '1') {
                if (($values['whatsapp_provider'] ?? '') === 'cloud_api' && !$whatsapp->isCloudConfigured()) {
                    $warning = 'Saved, but WhatsApp will not send yet: WHATSAPP_CLOUD_ACCESS_TOKEN and WHATSAPP_CLOUD_PHONE_NUMBER_ID are missing from .env.';
                } elseif (($values['whatsapp_provider'] ?? '') === 'callmebot' && CALLMEBOT_APIKEY === '') {
                    $warning = 'Saved, but WhatsApp will not send yet: CALLMEBOT_APIKEY is missing from .env.';
                } elseif (($values['admin_whatsapp_phone'] ?? '') === '') {
                    $warning = 'Saved, but admin WhatsApp alerts need an Admin WhatsApp phone.';
                }
            }
        }

        SettingsService::make()->saveGroup($group, $values);
        if ($warning !== null) {
            flash('error', $warning);
            redirect('admin/settings#' . self::settingsTabFor($group));
        }
        flash('success', ($group === 'meta_pixel' ? 'Meta Pixel' : ucfirst(str_replace('_', ' ', $group))) . ' settings updated.');
        redirect('admin/settings#' . self::settingsTabFor($group));
    }
}
