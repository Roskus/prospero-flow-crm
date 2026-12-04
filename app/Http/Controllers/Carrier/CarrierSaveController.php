<?php

declare(strict_types=1);

namespace App\Http\Controllers\Carrier;

use App\Http\Controllers\MainController;
use App\Http\Requests\CarrierSaveRequest;
use App\Models\Carrier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CarrierSaveController extends MainController
{
    /**
     * Name and country are unique in the catalog, enforced by the database. Creating a carrier
     * that was deleted restores it, so its devices keep pointing to the same carrier.
     */
    public function save(CarrierSaveRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $carrier = empty($data['id'])
            ? Carrier::onlyTrashed()->where('name', $data['name'])->where('country_id', $data['country_id'])->first() ?? new Carrier
            : Carrier::query()->findOrFail($data['id']);

        $carrier->fill(Arr::only($data, ['name', 'country_id', 'phone', 'website']));
        $carrier->deleted_at = null;

        try {
            $carrier->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('A carrier with this name already exists in this country.')]);
        }

        return redirect('/carrier')->with(['status' => 'success', 'message' => __('Carrier saved successfully')]);
    }
}
