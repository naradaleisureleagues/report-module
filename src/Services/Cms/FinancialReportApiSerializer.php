<?php

namespace LeisureLeagues\ReportModule\Services\Cms;

use App\Http\Controllers\Cp\Reports\FinancialReportController;
use SiteHelper;

final class FinancialReportApiSerializer
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function serialize(array $payload): array
    {
        $currencySymbol = (string) SiteHelper::getSetting('currency_symbol', '£');
        $source = (string) ($payload['source'] ?? '');
        $isLeagueSource = $source === 'League';

        $rows = collect($payload['report'] ?? [])->map(function ($row) use ($isLeagueSource) {
            return self::serializeRow($row, $isLeagueSource);
        })->values()->all();

        $back = self::serializeBack($payload);

        return [
            'meta' => [
                'source' => $source,
                'report_level' => (int) ($payload['reportLevel'] ?? 0),
                'source_id' => (int) ($payload['sourceId'] ?? 0),
                'previous_id' => $payload['previousId'] !== null ? (int) $payload['previousId'] : null,
                'start_date' => (string) ($payload['startDate'] ?? ''),
                'end_date' => (string) ($payload['endDate'] ?? ''),
                'comparison' => (bool) ($payload['comparison'] ?? false),
                'compare_weeks' => (int) ($payload['compareWeeks'] ?? 5),
                'sort_by' => (string) ($payload['sortBy'] ?? 'grossProfit'),
                'sort_desc' => (bool) ($payload['sortDesc'] ?? true),
                'currency_symbol' => $currencySymbol,
                'levels' => FinancialReportController::$REPORT_LEVELS,
            ],
            'back' => $back,
            'rows' => $rows,
            'totals' => self::serializeTotals($payload['totals'] ?? new \stdClass()),
            'compared_totals' => self::serializeComparedTotals($payload['comparedTotals'] ?? []),
        ];
    }

    private static function serializeRow(object $row, bool $isLeagueSource): array
    {
        $source = $row->source ?? null;
        $resolvedDrillDown = self::resolveDrillDown($source);
        $playingDay = null;
        $franchiseName = null;

        if ($isLeagueSource && isset($row->league)) {
            $playingDay = $row->league->playing_day ?? null;
            $franchiseName = $row->league->franchise->company ?? null;
        }

        return [
            'label' => (string) ($source->text ?? ''),
            'inactive' => ! (bool) ($row->count ?? false),
            'drill_down' => $resolvedDrillDown,
            'playing_day' => $playingDay,
            'franchise_name' => $franchiseName,
            'leagues_qty' => self::value($row, 'leaguesQty'),
            'pitches_qty' => self::value($row, 'pitchesQty'),
            'hours_booked' => self::value($row, 'hoursBooked'),
            'centre_cost' => self::value($row, 'centreCost'),
            'centre_cost_per_hour' => self::value($row, 'centreCostPerHour'),
            'centre_operating_profit' => self::value($row, 'centreOperatingProfit'),
            'staff_cost' => self::value($row, 'staffCost'),
            'hourly_staff_cost' => self::value($row, 'hourlyStaffCost'),
            'team_match_fee' => self::value($row, 'teamMatchFee'),
            'minutes_per_match' => self::value($row, 'minutesPerMatch'),
            'waste_potential_team_income' => self::value($row, 'wastePotentialTeamIncome'),
            'waste_potential_overpayment' => self::value($row, 'wastePotentialOverpayment'),
            'waste_time_not_used' => self::value($row, 'wasteTimeNotUsed'),
            'vacancies' => self::value($row, 'vacancies'),
            'waiting_list' => self::value($row, 'waitingList'),
            'spaces_available' => self::value($row, 'spacesAvailable'),
            'spaces_taken' => self::value($row, 'spacesTaken'),
            'max_teams' => self::value($row, 'maxTeams'),
            'new_window' => isset($source->newWindow) ? (bool) $source->newWindow : false,
            'draft_teams' => self::value($row, 'draftTeams'),
            'collection_pot' => self::value($row, 'collectionPot'),
            'income' => self::value($row, 'income'),
            'gross_profit' => self::value($row, 'grossProfit'),
            'down_on_max_value' => self::value($row, 'downOnMaxValue'),
            'down_on_max_percent' => self::value($row, 'downOnMaxPercent'),
        ];
    }

    private static function serializeTotals(object $totals): array
    {
        return [
            'leagues_qty' => self::value($totals, 'leaguesQty'),
            'pitches_qty' => self::value($totals, 'pitchesQty'),
            'hours_booked' => self::value($totals, 'hoursBooked'),
            'centre_cost' => self::value($totals, 'centreCost'),
            'centre_cost_per_hour' => self::value($totals, 'centreCostPerHour'),
            'centre_operating_profit' => self::value($totals, 'centreOperatingProfit'),
            'staff_cost' => self::value($totals, 'staffCost'),
            'hourly_staff_cost' => self::value($totals, 'hourlyStaffCost'),
            'team_match_fee' => self::value($totals, 'teamMatchFee'),
            'minutes_per_match' => self::value($totals, 'minutesPerMatch'),
            'waste_potential_team_income' => self::value($totals, 'wastePotentialTeamIncome'),
            'waste_potential_overpayment' => self::value($totals, 'wastePotentialOverpayment'),
            'waste_time_not_used' => self::value($totals, 'wasteTimeNotUsed'),
            'vacancies' => self::value($totals, 'vacancies'),
            'waiting_list' => self::value($totals, 'waitingList'),
            'spaces_available' => self::value($totals, 'spacesAvailable'),
            'spaces_taken' => self::value($totals, 'spacesTaken'),
            'max_teams' => self::value($totals, 'maxTeams'),
            'draft_teams' => self::value($totals, 'draftTeams'),
            'collection_pot' => self::value($totals, 'collectionPot'),
            'income' => self::value($totals, 'income'),
            'gross_profit' => self::value($totals, 'grossProfit'),
            'down_on_max_value' => self::value($totals, 'downOnMaxValue'),
            'down_on_max_percent' => self::value($totals, 'downOnMaxPercent'),
        ];
    }

    /**
     * @param  array<string, object>  $comparedTotals
     * @return array<string, array<string, mixed>>
     */
    private static function serializeComparedTotals(array $comparedTotals): array
    {
        $output = [];
        foreach ($comparedTotals as $weekStart => $totals) {
            $output[(string) $weekStart] = self::serializeTotals($totals);
        }

        return $output;
    }

    private static function value(object $row, string $key): mixed
    {
        return property_exists($row, $key) ? $row->{$key} : null;
    }

    /**
     * @return array{level: int|null, source_id: int|null, previous_id: int|null, league_id: int|null}
     */
    private static function resolveDrillDown(?object $source): array
    {
        $fallback = [
            'level' => isset($source->level) ? (int) $source->level : null,
            'source_id' => isset($source->sourceId) ? (int) $source->sourceId : null,
            'previous_id' => isset($source->previousId) ? (int) $source->previousId : null,
            'league_id' => isset($source->leagueId) ? (int) $source->leagueId : null,
        ];

        $url = (string) ($source->url ?? '');
        if ($url === '') {
            return $fallback;
        }

        if (preg_match('#/financial-report/(\d+)/(\d+)(?:/(\d+))?#', $url, $matches)) {
            return [
                'level' => isset($matches[1]) ? (int) $matches[1] : null,
                'source_id' => isset($matches[2]) ? (int) $matches[2] : null,
                'previous_id' => isset($matches[3]) ? (int) $matches[3] : null,
                'league_id' => null,
            ];
        }

        if (preg_match('#/leagues/(\d+)#', $url, $matches)) {
            return [
                'level' => null,
                'source_id' => null,
                'previous_id' => null,
                'league_id' => isset($matches[1]) ? (int) $matches[1] : null,
            ];
        }

        return $fallback;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{label: string, level: int, source_id: int|null, previous_id: int|null}|null
     */
    private static function serializeBack(array $payload): ?array
    {
        $reportLevel = (int) ($payload['reportLevel'] ?? 0);
        $previousId = $payload['previousId'] ?? null;
        $levels = FinancialReportController::$REPORT_LEVELS;

        return match ($reportLevel) {
            $levels['FRANCHISE'] => [
                'label' => 'Whitelabels',
                'level' => $levels['WHITELABEL'],
                'source_id' => null,
                'previous_id' => null,
            ],
            $levels['AREA_MANAGER'] => [
                'label' => 'Franchises',
                'level' => $levels['FRANCHISE'],
                'source_id' => $previousId !== null ? (int) $previousId : null,
                'previous_id' => null,
            ],
            $levels['LEAGUE'] => [
                'label' => 'Area Managers',
                'level' => $levels['AREA_MANAGER'],
                'source_id' => $previousId !== null ? (int) $previousId : null,
                'previous_id' => null,
            ],
            $levels['SINGLE_LEAGUE'] => [
                'label' => 'Leagues',
                'level' => $levels['LEAGUE'],
                'source_id' => $previousId !== null ? (int) $previousId : null,
                'previous_id' => null,
            ],
            default => null,
        };
    }
}
