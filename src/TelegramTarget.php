<?php

namespace Salikhov\TelegramLogTarget;

use yii\log\Target;
use yii\web\HttpException;

/**
 * TelegramTarget sends error logs to Telegram chat.
 *
 * Only 5xx server errors (status codes 500-599) and exceptions are sent.
 *
 * Configuration example:
 * ```php
 * 'log' => [
 *     'targets' => [
 *         [
 *             'class' => \Salikhov\TelegramLogTarget\TelegramTarget::class,
 *             'levels' => ['error'],
 *             'chat_id' => env('TELEGRAM_ERROR_CHAT_ID'),
 *             'bot_token' => env('TELEGRAM_BOT_TOKEN'),
 *             'title' => 'API Error',
 *         ],
 *     ],
 * ],
 * ```
 *
 * @author Salikhov
 * @package salikhov/yii2-telegram-log-target
 */
class TelegramTarget extends Target
{
    /**
     * Telegram chat ID to send errors to.
     * Can be a user ID, group ID, or channel username.
     */
    public ?string $chat_id = null;

    /**
     * Telegram bot token.
     * Get it from @BotFather on Telegram.
     */
    public ?string $bot_token = null;

    /**
     * Title prefix for error messages.
     * Will be displayed in bold at the top of each message.
     */
    public string $title = 'Error';

    /**
     * Exports log messages to Telegram.
     * Only sends 5xx server errors and exceptions.
     */
    public function export(): void
    {
        $chat_id = $this->chat_id;
        $bot_token = $this->bot_token;

        if (empty($chat_id) || empty($bot_token)) {
            return;
        }

        foreach ($this->messages as $message) {
            if ($this->is5xxError($message)) {
                $text = $this->formatTelegramMessage($message);
                $this->send($chat_id, $bot_token, $text);
            }
        }
    }

    /**
     * Send message to Telegram.
     * Handles message chunking for messages exceeding 4096 characters.
     */
    private function send(string $chat_id, string $bot_token, string $message): void
    {
        foreach (str_split($message, 4096) as $chunk) {
            $url = "https://api.telegram.org/bot{$bot_token}/sendMessage?" . http_build_query([
                'chat_id' => $chat_id,
                'parse_mode' => 'HTML',
                'text' => $chunk,
            ]);
            @file_get_contents($url);
        }
    }

    /**
     * Check if log message is a 5xx server error or exception.
     */
    private function is5xxError(array $message): bool
    {
        $logContent = $message[0];

        if ($logContent instanceof \Throwable) {
            if ($logContent instanceof HttpException) {
                return $logContent->statusCode >= 500 && $logContent->statusCode < 600;
            }
            // Any other exception is considered a server error
            return true;
        }

        if (is_string($logContent)) {
            // Check for HTTP status code in exception message
            if (preg_match('/HttpException.*?(\d{3})/', $logContent, $matches)) {
                $code = (int)$matches[1];
                return $code >= 500 && $code < 600;
            }
            // Check for exception keywords
            if (str_contains($logContent, 'Exception') || str_contains($logContent, 'Error')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Format log message for Telegram with HTML markup.
     */
    private function formatTelegramMessage(array $message): string
    {
        $logContent = $message[0];
        $timestamp = date('Y-m-d H:i:s', (int)$message[3]);

        $text = "<b>{$this->title}</b>\n";
        $text .= "{$timestamp}\n\n";

        if ($logContent instanceof \Throwable) {
            $text .= "<b>Error:</b> " . htmlspecialchars($logContent->getMessage()) . "\n\n";
            $text .= "<b>File:</b> " . htmlspecialchars($logContent->getFile()) . ":" . $logContent->getLine() . "\n\n";
            $text .= "<pre>" . htmlspecialchars($logContent->getTraceAsString()) . "</pre>";
        } else {
            $text .= "<pre>" . htmlspecialchars((string)$logContent) . "</pre>";
        }

        return $text;
    }
}
