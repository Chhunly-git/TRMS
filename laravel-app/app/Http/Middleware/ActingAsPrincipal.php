<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\ActingService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acting mode (ធ្វើការជំនួស): when the request carries `X-Acting-For: <userId>` (or `?acting_for=` for
 * file links opened in a new tab), and the logged-in user currently acts for that user, the request is
 * handled AS that user (rank, Workflow Setup, assignments). The real user is kept in a request attribute
 * so that new movements/assignments record who actually clicked.
 *
 * Only the actions below may be done on someone's behalf. Other GET requests simply run as the
 * logged-in user; other write requests are refused.
 */
class ActingAsPrincipal
{
    private const ACTABLE_METHODS = [
        // reading (limited to unfinished documents of the principal, see InboundDocument::scopeAccessibleByViewer)
        'index', 'stats', 'show', 'getTrackingFlow', 'recipientsOptions', 'routingSlipData',
        'viewOriginalFile', 'viewAnnotatedFile', 'downloadOriginalFile', 'downloadAnnotatedFile',
        'viewAssignmentAnnotatedFile', 'downloadAssignmentAnnotatedFile',
        'myConfig',
        // actions
        'dgAnnotate', 'forward', 'acknowledge', 'recall',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $raw = $request->header('X-Acting-For', $request->query('acting_for'));
        if ($raw === null || $raw === '' || $raw === 'null') {
            return $next($request);
        }

        $realUser = $request->user();
        if (! $realUser) {
            return $next($request);
        }

        $method = $request->route()?->getActionMethod();
        if (! in_array($method, self::ACTABLE_METHODS, true)) {
            if ($request->isMethod('GET')) {
                return $next($request); // run as self
            }

            return response()->json([
                'success' => false,
                'message' => 'មុខងារនេះមិនអាចធ្វើជំនួសបានទេ។ សូមប្តូរទៅធ្វើការក្នុងនាមខ្លួនឯង!',
            ], 403);
        }

        $principalId = (int) $raw;
        if ($realUser->isAdminAccount() || ! ActingService::canActFor($realUser, $principalId)) {
            return response()->json([
                'success' => false,
                'message' => 'លោកអ្នកមិនមានសិទ្ធិធ្វើការជំនួសមន្ត្រីនេះទេ (ឬការជំនួសបានផុតកំណត់)!',
            ], 403);
        }

        $principal = User::with(['position', 'department', 'office'])->find($principalId);
        if (! $principal || $principal->isAdminAccount()) {
            return response()->json(['success' => false, 'message' => 'រកមិនឃើញមន្ត្រីដែលត្រូវធ្វើការជំនួសទេ!'], 404);
        }

        $request->attributes->set(ActingService::REQUEST_ATTRIBUTE, $realUser);
        Auth::setUser($principal);
        $request->setUserResolver(fn () => $principal);

        return $next($request);
    }
}
