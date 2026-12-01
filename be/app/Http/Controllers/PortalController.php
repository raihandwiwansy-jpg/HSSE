<?php

namespace App\Http\Controllers;

use App\Services\PortalService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PortalController extends Controller
{
    use ApiResponse;

    /** InTes employees for the location owner picker. */
    public function employees(Request $request, PortalService $portal)
    {
        $employees = collect($portal->employees());

        if ($search = trim((string) $request->query('search'))) {
            $needle = Str::lower($search);
            $employees = $employees->filter(function ($employee) use ($needle) {
                $haystack = Str::lower(implode(' ', array_filter([
                    $employee['nama'], $employee['jabatan'], $employee['unit'], $employee['nrk'],
                ])));
                return Str::contains($haystack, $needle);
            });
        }

        return $this->success($employees->take(50)->values());
    }
}
