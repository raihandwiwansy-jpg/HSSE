<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Services\PortalService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocationController extends Controller
{
    use ApiResponse;

    public function index()
    {
        return $this->success(Location::with('owners')->orderBy('name')->get());
    }

    public function store(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255|unique:locations,name']);

        $location = Location::create(['name' => $request->name]);

        return $this->success($location->load('owners'), 'Lokasi berhasil ditambahkan', 201);
    }

    public function update(Request $request, $id)
    {
        $location = Location::findOrFail($id);

        $request->validate(['name' => 'required|string|max:255|unique:locations,name,' . $location->id]);

        $location->update(['name' => $request->name]);

        return $this->success($location->load('owners'), 'Lokasi berhasil diupdate');
    }

    public function destroy($id)
    {
        Location::findOrFail($id)->delete();

        return $this->success(null, 'Lokasi berhasil dihapus');
    }

    /**
     * Replace the owners (pemilik lokasi) of a location.
     * Names and positions come from InTes, not from the request, so the list
     * cannot contain someone who is not an active employee.
     */
    public function syncOwners(Request $request, PortalService $portal, $id)
    {
        $location = Location::findOrFail($id);

        $validated = $request->validate([
            'employee_ids' => 'present|array',
            'employee_ids.*' => 'string|distinct',
        ]);

        $employees = collect($portal->employees())->keyBy('employee_id');

        $unknown = collect($validated['employee_ids'])->reject(fn ($id) => $employees->has($id));
        if ($unknown->isNotEmpty()) {
            return $this->error('Karyawan tidak ditemukan di InTes: ' . $unknown->implode(', '), 422);
        }

        DB::transaction(function () use ($location, $validated, $employees) {
            $location->owners()->whereNotIn('employee_id', $validated['employee_ids'])->delete();

            foreach ($validated['employee_ids'] as $employeeId) {
                $employee = $employees[$employeeId];
                $location->owners()->updateOrCreate(
                    ['employee_id' => $employeeId],
                    [
                        'nama' => $employee['nama'],
                        'jabatan' => $employee['jabatan'],
                        'unit' => $employee['unit'],
                        'email' => $employee['email'],
                    ]
                );
            }
        });

        return $this->success($location->load('owners'), 'Pemilik lokasi berhasil disimpan');
    }
}
