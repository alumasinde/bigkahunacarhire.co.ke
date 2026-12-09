<?php
declare(strict_types=1);

/**
 * Telegram team alerts (free). A bot posts admin alerts into a Telegram
 * group, so everyone in the group gets a phone notification.
 *
 * Setup: create a bot with @BotFather, put its token in .env as
 * TELEGRAM_BOT_TOKEN, add the bot to your team group, then put the
 * group's chat ID in Admin -> Settings -> Notifications.
 */
final class TelegramService
{
    public static function configured(): bool
    {
        return TELEGRAM_BOT_TOKEN !== '';
    }

    public function send(string $chatId, string $text): void
    {
        if (!self::configured()) {
            throw new RuntimeException('Telegram is not configured. Set TELEGRAM_BOT_TOKEN in .env.');
        }
        if ($chatId === '') {
            throw new RuntimeException('Add the Telegram chat ID in Admin -> Settings -> Notifications.');
        }

        $ch = curl_init('https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN . '/sendMessage');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'chat_id' => $chatId,
                'text' => mb_substr($text, 0, 4000),
                'disable_web_page_preview' => 'true',
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Telegram request failed: ' . $error);
        }
        $json = json_decode((string) $body, true);
        if ($status !== 200 || empty($json['ok'])) {
            throw new RuntimeException('Telegram error: ' . (string) ($json['description'] ?? ('HTTP ' . $status)));
        }
    }
}
