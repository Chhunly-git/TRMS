<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramController extends Controller
{
    protected TelegramService $telegram;

    public function __construct(TelegramService $telegram)
    {
        $this->telegram = $telegram;
    }

    /**
     * Get current user's Telegram connection status and bot info.
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $bot = $this->telegram->getBotInfo();

        return response()->json([
            'configured' => $this->telegram->isConfigured(),
            'connected' => !empty($user->telegram_chat_id),
            'telegram_chat_id' => $user->telegram_chat_id,
            'telegram_username' => $user->telegram_username,
            'bot_username' => $bot['username'] ?? null,
            'bot_name' => $bot['first_name'] ?? 'TRMS Bot',
        ]);
    }

    /**
     * Create a temporary 1-Click deep-link token for linking Telegram.
     */
    public function createLinkToken(Request $request): JsonResponse
    {
        $result = $this->telegram->createLinkToken($request->user());
        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * Poll Telegram getUpdates to verify /start link_{token} and bind chat_id automatically.
     */
    public function verifyLink(Request $request): JsonResponse
    {
        $request->validate([
            'token' => 'required|string|max:120',
        ]);

        $result = $this->telegram->verifyLinkToken($request->user(), $request->input('token'));
        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * Save or disconnect manual Telegram Chat ID / Username.
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $request->validate([
            'telegram_chat_id' => 'nullable|string|max:100',
            'telegram_username' => 'nullable|string|max:100',
        ]);

        $user = $request->user();
        $chatId = trim((string) ($request->input('telegram_chat_id') ?? ''));
        $username = ltrim(trim((string) ($request->input('telegram_username') ?? '')), '@');

        $user->update([
            'telegram_chat_id' => $chatId !== '' ? $chatId : null,
            'telegram_username' => $username !== '' ? $username : null,
        ]);

        return response()->json([
            'success' => true,
            'message' => $chatId !== ''
                ? 'បានរក្សាទុកការកំណត់ Telegram ដោយជោគជ័យ!'
                : 'បានផ្តាច់ការភ្ជាប់ Telegram ដោយជោគជ័យ!',
            'connected' => $chatId !== '',
            'telegram_chat_id' => $user->telegram_chat_id,
            'telegram_username' => $user->telegram_username,
        ]);
    }

    /**
     * Send a test notification to the specified or saved Chat ID.
     */
    public function test(Request $request): JsonResponse
    {
        $user = $request->user();
        $chatId = trim((string) ($request->input('chat_id') ?: ($user->telegram_chat_id ?? '')));

        $result = $this->telegram->testConnection($chatId !== '' ? $chatId : null);
        return response()->json($result, $result['success'] ? 200 : 400);
    }
}
