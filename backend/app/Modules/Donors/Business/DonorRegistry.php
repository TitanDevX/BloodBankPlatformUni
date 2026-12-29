<?php

namespace App\Modules\Donors\Business;

use App\Models\DonorProfile;
use App\Modules\Donations\Business\IntakeAccess;
use App\Modules\Donors\DataAccess\DonorQueries;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DonorRegistry
{
    public function __construct(private readonly DonorQueries $donors) {}

    public function register(Request $request, array $data): array
    {
        return DB::transaction(function () use ($request, $data) {
            app(IntakeAccess::class)->actor($request, 'donors.manage');

            return $this->createOrReuse($data);
        });
    }

    private function createOrReuse(array $data): array
    {
        $existing = isset($data['national_id']) && $data['national_id'] !== '' ? $this->donors->byNationalId($data['national_id']) : null;
        if ($existing) {
            return [$existing, true];
        }
        try {
            return [$this->donors->create($data + ['donor_reference' => 'DNR-'.Str::upper((string) Str::ulid()), 'created_at' => now()]), false];
        } catch (QueryException $error) {
            if (($error->errorInfo[1] ?? null) !== 1062 || (! isset($data['national_id']) || $data['national_id'] === '')) {
                throw $error;
            }

            return [$this->donors->lockByNationalId($data['national_id']), true];
        }
    }

    public function update(Request $request, int $id, array $data): DonorProfile
    {
        try {
            return DB::transaction(function () use ($request, $id, $data) {
                app(IntakeAccess::class)->actor($request, 'donors.manage');

                return $this->donors->update($id, $data);
            });
        } catch (QueryException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw new ConflictHttpException('That national identifier already belongs to another donor profile.');
            }
            throw $error;
        }
    }
}
