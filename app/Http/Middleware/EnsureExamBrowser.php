<?php

namespace App\Http\Middleware;

use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Services\ExamPackageResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureExamBrowser
{
    /**
     * Deteksi apakah request berasal dari aplikasi ujian resmi (SKAGATGT EXAM Android atau SEB).
     *
     * @return array{
     *     allowed: bool,
     *     is_android_exam: bool,
     *     is_seb: bool,
     *     is_general_portal_app: bool,
     *     user_agent: string,
     *     requested_with: string
     * }
     */
    public static function detectClient(Request $request): array
    {
        $userAgent = (string) ($request->header('User-Agent')
            ?: $request->header('X-User-Agent')
            ?: $request->server('HTTP_USER_AGENT', ''));

        $requestedWith = trim((string) (
            $request->header('X-Requested-With')
            ?: $request->header('X-Requested-Package')
            ?: $request->header('X-Package-ID')
            ?: $request->server('HTTP_X_REQUESTED_WITH')
            ?: $request->server('REDIRECT_HTTP_X_REQUESTED_WITH')
            ?: ''
        ));

        $kioskKey = (string) config('exam.kiosk_user_agent', 'SkagaExamKiosk');
        $sebKey = (string) config('exam.seb_user_agent', 'SEB');

        $defaultExamPackages = config('exam.allowed_packages', [
            'com.rdevsmartdigital.newexambrordev',
            'com.rdeveloper.smkn3tanahgrogot',
            'com.rdeveloper.smkn3tgt',
            'com.rdeveloper.skagatgtexam',
            'com.skagatgt.exam',
        ]);

        $packageConfig = config('exam.kiosk_package_id');
        $configuredPackages = $packageConfig ? explode(',', (string) $packageConfig) : [];

        $allowedPackages = array_unique(array_filter(array_map(
            fn (string $pkg): string => strtolower(trim($pkg)),
            array_merge($defaultExamPackages, $configuredPackages)
        )));

        $lowerUa = strtolower($userAgent);
        $lowerPkg = strtolower($requestedWith);

        $isSkagaMapExamMode = ($kioskKey !== '' && str_contains($lowerUa, strtolower($kioskKey)))
            || str_contains($lowerUa, 'skagaexamkiosk');

        $isGeneralPortalApp = (
            str_contains($lowerPkg, 'id.sch.smkn3tgt.map')
            || str_contains($lowerPkg, '.map')
            || str_contains($lowerUa, 'skagamap')
        ) && ! ($isSkagaMapExamMode && ! str_contains($lowerUa, 'skagamap-webview'));

        $isKnownExamPackage = ! $isGeneralPortalApp && $lowerPkg !== '' && (
            in_array($lowerPkg, $allowedPackages, true)
            || str_contains($lowerPkg, 'newexambrordev')
            || str_contains($lowerPkg, 'rdevsmartdigital')
            || ((str_contains($lowerPkg, 'smkn3') || str_contains($lowerPkg, 'skaga') || str_contains($lowerPkg, 'rdeveloper'))
                && (str_contains($lowerPkg, 'exam') || str_contains($lowerPkg, 'kiosk') || str_contains($lowerPkg, 'cbt') || str_contains($lowerPkg, 'bro')))
        );

        $isExamUserAgent = ! $isGeneralPortalApp && (
            ($kioskKey !== '' && str_contains($lowerUa, strtolower($kioskKey)))
            || str_contains($lowerUa, 'skagaexam')
            || (str_contains($lowerUa, 'skagatgt') && str_contains($lowerUa, 'exam'))
        );

        $isAndroidExam = $isKnownExamPackage || $isExamUserAgent;

        $isSeb = ($sebKey !== '' && str_contains($userAgent, $sebKey))
            || str_contains($userAgent, 'SafeExamBrowser');

        return [
            'allowed' => $isAndroidExam || $isSeb,
            'is_android_exam' => $isAndroidExam,
            'is_seb' => $isSeb,
            'is_general_portal_app' => $isGeneralPortalApp,
            'user_agent' => $userAgent,
            'requested_with' => $requestedWith,
        ];
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('exam.enforce_browser_check', true)) {
            return $next($request);
        }

        if (! $this->shouldRequireExamBrowser($request)) {
            return $next($request);
        }

        $client = self::detectClient($request);

        if ($client['allowed']) {
            return $next($request);
        }

        Log::warning('EnsureExamBrowser rejected request', [
            'url' => $request->fullUrl(),
            'user_agent' => $client['user_agent'],
            'x_requested_with' => $client['requested_with'] ?: null,
            'is_general_portal_app' => $client['is_general_portal_app'],
            'ip' => $request->ip(),
        ]);

        return response()->view('errors.403-exam-browser', [
            'userAgent' => $client['user_agent'],
            'requestedWith' => $client['requested_with'],
            'isGeneralPortalApp' => $client['is_general_portal_app'],
        ], 403);
    }

    protected function shouldRequireExamBrowser(Request $request): bool
    {
        $routeAttempt = $request->route('attempt');
        if ($routeAttempt !== null) {
            $attempt = $routeAttempt instanceof ExamAttempt
                ? $routeAttempt->loadMissing('package')
                : ExamAttempt::query()->with('package')->find((int) $routeAttempt);

            if ($attempt?->package) {
                return (bool) $attempt->package->require_exam_browser;
            }
        }

        $packageId = $request->input('exam_package_id');
        if ($packageId !== null && (int) $packageId > 0) {
            $package = ExamPackage::query()->find((int) $packageId);
            if ($package) {
                return (bool) $package->require_exam_browser;
            }
        }

        $examContext = (array) $request->session()->get('cbt_active_exam', []);
        if ($examContext !== []) {
            $resolved = app(ExamPackageResolver::class)->resolveForStudentContext($examContext);
            if ($resolved) {
                return (bool) $resolved->require_exam_browser;
            }
        }

        return true;
    }
}
