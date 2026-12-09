<?php
declare(strict_types=1);

/**
 * "Track booking": a customer who lost their private link enters the booking
 * reference and the phone number used, and is taken to their booking page.
 * Limited to 5 tries per 15 minutes per browser to stop guessing.
 */
final class TrackController
{
    private const MAX_TRIES = 5;
    private const WINDOW = 900;

    private function seo(): array
    {
        return array_merge(seo_for('booking'), [
            'title' => 'Track Your Booking | ' . setting('general', 'site_name', 'Big Kahuna Car Hire'),
            'description' => 'Check the status of your Big Kahuna car hire booking, pay and upload documents.',
            'robots' => 'noindex, follow',
        ]);
    }

    public function show(): void
    {
        $old = $_SESSION['old_track'] ?? [];
        unset($_SESSION['old_track']);
        view('track', ['seo' => $this->seo(), 'old' => $old]);
    }

    public function find(): void
    {
        if (!verify_csrf()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('track');
        }

        $now = time();
        $tries = array_values(array_filter((array)($_SESSION['track_tries'] ?? []), static fn($t) => (int)$t > $now - self::WINDOW));
        if (count($tries) >= self::MAX_TRIES) {
            flash('error', 'Too many attempts. Please wait 15 minutes, or WhatsApp us with your booking reference.');
            redirect('track');
        }

        $ref = strtoupper(preg_replace('/\s+/', '', (string)($_POST['booking_ref'] ?? '')) ?? '');
        if ($ref !== '' && !str_starts_with($ref, 'BK-') && preg_match('/^[A-F0-9]{6,12}$/', $ref)) $ref = 'BK-' . $ref;
        $phoneDigits = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? '')) ?? '';
        $_SESSION['old_track'] = ['booking_ref' => $ref, 'phone' => (string)($_POST['phone'] ?? '')];

        if ($ref === '' || strlen($phoneDigits) < 9) {
            flash('error', 'Enter your booking reference and the phone number you booked with.');
            redirect('track');
        }

        $stmt = Database::connection()->prepare('SELECT id, booking_ref, phone FROM bookings WHERE booking_ref = :ref LIMIT 1');
        $stmt->execute([':ref' => $ref]);
        $booking = $stmt->fetch();
        $bookingDigits = $booking ? (preg_replace('/\D+/', '', (string)$booking['phone']) ?? '') : '';

        // Compare the last 9 digits so 0712…, 712… and +254712… all match.
        if (!$booking || $bookingDigits === '' || substr($bookingDigits, -9) !== substr($phoneDigits, -9)) {
            $tries[] = $now;
            $_SESSION['track_tries'] = $tries;
            flash('error', 'We could not find a booking with that reference and phone number. Check both and try again.');
            redirect('track');
        }

        unset($_SESSION['old_track'], $_SESSION['track_tries']);
        $url = BookingService::make()->issueFollowupLink(['id' => (int)$booking['id'], 'booking_ref' => $booking['booking_ref']]);
        AuditService::make()->log('booking.tracked', 'Customer opened booking ' . $booking['booking_ref'] . ' with reference + phone.', (int)$booking['id'], 'booking', (int)$booking['id']);
        header('Location: ' . $url);
        exit;
    }
}
