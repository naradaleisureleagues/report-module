<?php

namespace LeisureLeagues\ReportModule\Controllers\Cms;

use App\Http\Controllers\Cp\Reports\FinancialReportController as LegacyFinancialReportController;
use Cartalyst\Sentinel\Laravel\Facades\Sentinel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use LeisureLeagues\BaseModule\Controllers\Controller;
use LeisureLeagues\ReportModule\Services\Cms\FinancialReportApiSerializer;
use Tymon\JWTAuth\Facades\JWTAuth;

class FinancialReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $jwtUser = JWTAuth::user();
            if ($jwtUser === null) {
                return response()->json([
                    'status' => false,
                    'errors' => ['code' => 'UNAUTHORIZED', 'message' => 'Invalid token'],
                ], JsonResponse::HTTP_UNAUTHORIZED);
            }

            $sentinelUser = Sentinel::findById($jwtUser->id);
            if ($sentinelUser === null) {
                return response()->json([
                    'status' => false,
                    'errors' => ['code' => 'UNAUTHORIZED', 'message' => 'User not found'],
                ], JsonResponse::HTTP_UNAUTHORIZED);
            }

            Sentinel::login($sentinelUser);
            $this->mapQueryToLegacyRouteParams($request);

            $engine = app(LegacyFinancialReportController::class);
            $legacyResponse = $engine->index();
            $payload = $this->extractPayloadFromLegacyResponse($legacyResponse, $request);

            return response()->json([
                'status' => true,
                'data' => FinancialReportApiSerializer::serialize($payload),
            ]);
        } catch (\RuntimeException $exception) {
            return response()->json([
                'status' => false,
                'errors' => [
                    'code' => 'FORBIDDEN',
                    'message' => $exception->getMessage(),
                ],
            ], JsonResponse::HTTP_FORBIDDEN);
        } catch (\Throwable $exception) {
            return response()->json([
                'status' => false,
                'errors' => [
                    'code' => 'INVALID_REQUEST',
                    'message' => $exception->getMessage(),
                ],
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function mapQueryToLegacyRouteParams(Request $request): void
    {
        $route = $request->route();
        if (! $route) {
            return;
        }

        foreach (['level', 'source_id', 'previous_id'] as $param) {
            $value = $request->query($param);
            if ($value !== null && $value !== '') {
                $route->setParameter($param, $value);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPayloadFromLegacyResponse(mixed $legacyResponse, Request $request): array
    {
        if ($legacyResponse instanceof RedirectResponse) {
            throw new \RuntimeException('You don\'t have access to see this report.');
        }

        if (! $legacyResponse instanceof View) {
            throw new \RuntimeException('Unexpected financial report response type.');
        }

        $data = $legacyResponse->getData();
        $levels = LegacyFinancialReportController::$REPORT_LEVELS;
        $reportLevel = (int) ($request->query('level') ?? $levels['WHITELABEL']);
        $sourceId = (int) ($request->query('source_id') ?? 0);
        $previousId = $request->query('previous_id');

        return [
            'report' => $data['report'] ?? [],
            'totals' => $data['totals'] ?? new \stdClass(),
            'comparedTotals' => $data['comparedTotals'] ?? [],
            'compareWeeks' => $data['compareWeeks'] ?? 5,
            'comparison' => (bool) ($data['comparison'] ?? false),
            'sortBy' => $data['sortBy'] ?? 'grossProfit',
            'sortDesc' => (bool) ($data['sortDesc'] ?? true),
            'source' => $data['source'] ?? '',
            'backButton' => $data['backButton'] ?? null,
            'reportLevel' => $reportLevel,
            'sourceId' => $sourceId,
            'previousId' => $previousId !== null && $previousId !== '' ? (int) $previousId : null,
            'startDate' => $this->toIsoDate((string) ($data['startDate'] ?? '')),
            'endDate' => $this->toIsoDate((string) ($data['endDate'] ?? '')),
        ];
    }

    private function toIsoDate(string $legacyDate): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $legacyDate)) {
            return $legacyDate;
        }

        $parsed = \DateTime::createFromFormat('d-m-Y', $legacyDate);

        return $parsed ? $parsed->format('Y-m-d') : $legacyDate;
    }
}
