<?php

namespace App\Modules\Donations\Business;

use App\Models\Donation;
use Illuminate\Validation\ValidationException;

class CollectionLabels
{
    private const PREFIX = 'BBP1:';

    public const DEFAULT_SAMPLE_COUNT = 4;

    public const MAX_SAMPLE_COUNT = 99;

    public function prepare(Donation $attempt, int $sampleCount): array
    {
        $prefix = self::PREFIX.$attempt->id.':';

        return [
            'donation_reference' => $attempt->donation_reference,
            'bag_reference' => $prefix.'B',
            'sample_references' => array_map(fn (int $number) => $prefix.sprintf('S%02d', $number), range(1, $sampleCount)),
        ];
    }

    public function validate(Donation $attempt, string $bag, array $samples): void
    {
        $prefix = self::PREFIX.$attempt->id.':';
        if ($this->isPlatformLabel($bag) && $bag !== $prefix.'B') {
            throw ValidationException::withMessages(['bag_reference' => 'Use the bag label for this donation.']);
        }

        foreach ($samples as $sample) {
            if ($this->isPlatformLabel($sample) && ! preg_match('/\A'.preg_quote($prefix, '/').'S(?:0[1-9]|[1-9][0-9])\z/', $sample)) {
                throw ValidationException::withMessages(['samples' => 'Use sample labels for this donation.']);
            }
        }
    }

    private function isPlatformLabel(string $reference): bool
    {
        return str_starts_with(strtoupper($reference), self::PREFIX);
    }
}
