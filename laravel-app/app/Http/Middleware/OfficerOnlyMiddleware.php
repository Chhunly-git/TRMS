<?php

namespace App\Http\Middleware;

use App\Http\Controllers\API\InboundDocumentController;
use App\Http\Controllers\API\OutboundDocumentController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OfficerOnlyMiddleware
{
    /**
     * Admin-only emergency tools that live inside officer route groups.
     * ADMIN may call only these; they never let ADMIN approve or act as DG.
     */
    private const ADMIN_EMERGENCY_ACTIONS = [
        OutboundDocumentController::class.'@recall',
        OutboundDocumentController::class.'@reassign',
        OutboundDocumentController::class.'@cancel',
        OutboundDocumentController::class.'@destroy',
        InboundDocumentController::class.'@destroy',
    ];

    /**
     * ហាមឃាត់គណនីអ្នកគ្រប់គ្រងប្រព័ន្ធ (ADMIN) មិនឱ្យចូលប្រើប្រាស់មុខងារប្រតិបត្តិការរបស់មន្ត្រី (USER)
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->isAdminAccount() && ! in_array($request->route()?->getActionName(), self::ADMIN_EMERGENCY_ACTIONS, true)) {
            return response()->json([
                'success' => false,
                'message' => 'គណនីអ្នកគ្រប់គ្រងប្រព័ន្ធ (ADMIN) មិនត្រូវបានអនុញ្ញាតឱ្យប្រើប្រាស់មុខងារប្រតិបត្តិការរបស់មន្ត្រីឡើយ។ សូមប្រើគណនីមន្ត្រី (USER) ផ្ទាល់ខ្លួន។',
            ], 403);
        }

        return $next($request);
    }
}
