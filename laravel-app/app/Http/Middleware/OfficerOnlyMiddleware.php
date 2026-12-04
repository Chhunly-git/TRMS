<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OfficerOnlyMiddleware
{
    /**
     * ហាមឃាត់គណនីអ្នកគ្រប់គ្រងប្រព័ន្ធ (ADMIN) មិនឱ្យចូលប្រើប្រាស់មុខងារប្រតិបត្តិការរបស់មន្ត្រី (USER)
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->isAdminAccount()) {
            return response()->json([
                'success' => false,
                'message' => 'គណនីអ្នកគ្រប់គ្រងប្រព័ន្ធ (ADMIN) មិនត្រូវបានអនុញ្ញាតឱ្យប្រើប្រាស់មុខងារប្រតិបត្តិការរបស់មន្ត្រីឡើយ។ សូមប្រើគណនីមន្ត្រី (USER) ផ្ទាល់ខ្លួន។',
            ], 403);
        }

        return $next($request);
    }
}
