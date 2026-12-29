<?php

namespace App\Modules\Analytics\DataAccess;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ForecastDemandHistory
{
    public static function demoReference(array $series, CarbonImmutable $day): string
    {
        $rh = $series['rh_factor'] === '+' ? 'P' : 'N';

        return 'DEMO-DEMAND-'.$day->format('Ymd').'-'.$series['component_type'].'-'.$series['abo_group'].$rh;
    }

    public function readDemo(int $bank, array $series, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $expected = [];
        for ($day = $from; $day < $to; $day = $day->addDay()) {
            $expected[self::demoReference($series, $day)] = $day->toDateString();
        }

        $observed = DB::table('requests')->where('addressed_bank_id', $bank)->where($series)
            ->where('matching_policy_version', 'local-demo-v1')
            ->whereIn('request_reference', array_keys($expected))
            ->get(['request_reference', 'submitted_at', 'quantity_units'])->keyBy('request_reference');
        $history = [];
        foreach ($expected as $reference => $date) {
            $row = $observed->get($reference);
            if (! $row || CarbonImmutable::parse($row->submitted_at, 'UTC')
                ->setTimezone($from->timezone)->toDateString() !== $date) {
                return null;
            }
            $history[] = ['date' => $date, 'units_requested' => (int) $row->quantity_units];
        }

        return $history;
    }

    public function read(int $bank, array $series, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('requests')->where('addressed_bank_id', $bank)
            ->where($series)
            ->where('submitted_at', '>=', $from->utc())
            ->where('submitted_at', '<', $to->utc())
            ->get(['submitted_at', 'quantity_units']);

        $counts = $rows->groupBy(fn ($row) => CarbonImmutable::parse($row->submitted_at, 'UTC')
            ->setTimezone($from->timezone)->toDateString())
            ->map(fn ($day) => (int) $day->sum('quantity_units'));

        $history = [];
        for ($day = $from; $day < $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $history[] = ['date' => $date, 'units_requested' => $counts->get($date, 0)];
        }

        return $history;
    }
}
