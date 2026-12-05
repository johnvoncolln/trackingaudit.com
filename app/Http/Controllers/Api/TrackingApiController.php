<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\DelegateTrackersJob;
use App\Models\User;
use App\Services\CarrierDetector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackingApiController extends Controller
{
    public function store(Request $request, string $apiToken): JsonResponse
    {
        $user = User::where('api_token', $apiToken)->first();

        if (! $user) {
            return response()->json(['error' => 'Invalid API token.'], 404);
        }

        $records = $request->filled('tracking_number')
            ? [$this->validateSingle($request)]
            : $this->validateBatch($request);

        $records = array_map(function (array $record) {
            $record['carrier'] = CarrierDetector::detect($record['tracking_number'])->value;

            return $record;
        }, $records);

        DelegateTrackersJob::dispatch($user, $records);

        $count = count($records);

        return response()->json([
            'message' => "Accepted {$count} tracking ".($count === 1 ? 'number' : 'numbers').' for processing.',
            'accepted' => $count,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateSingle(Request $request): array
    {
        return $request->validate([
            'tracking_number' => ['required', 'string', 'max:50'],
            'reference_id' => ['nullable', 'string', 'max:50'],
            'reference_name' => ['nullable', 'string', 'max:100'],
            'recipient_name' => ['nullable', 'string', 'max:200'],
            'recipient_email' => ['nullable', 'email', 'max:200'],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function validateBatch(Request $request): array
    {
        $validated = $request->validate([
            'tracking_numbers' => ['required', 'array', 'max:1500'],
            'tracking_numbers.*.tracking_number' => ['required', 'string', 'max:50'],
            'tracking_numbers.*.reference_id' => ['nullable', 'string', 'max:50'],
            'tracking_numbers.*.reference_name' => ['nullable', 'string', 'max:100'],
            'tracking_numbers.*.recipient_name' => ['nullable', 'string', 'max:200'],
            'tracking_numbers.*.recipient_email' => ['nullable', 'email', 'max:200'],
        ]);

        return $validated['tracking_numbers'];
    }
}
