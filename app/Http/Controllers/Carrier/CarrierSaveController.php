<?php

declare(strict_types=1);

namespace App\Http\Controllers\Carrier;

use App\Http\Controllers\MainController;
use App\Http\Requests\CarrierSaveRequest;
use App\Models\Carrier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CarrierSaveController extends MainController
{
    /**
     * Name and country are unique in the catalog: the check is repeated inside the transaction;
     * deleted carriers keep their name free.
     */
    public function save(CarrierSaveRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            $carrier = empty($data['id'])
                ? new Carrier
                : Carrier::query()->findOrFail($data['id']);

            $nameTaken = Carrier::query()
                ->where('name', $data['name'])
                ->where(fn (Builder $query) => empty($data['country_id'])
                    ? $query->whereNull('country_id')
                    : $query->where('country_id', $data['country_id']))
                ->when($carrier->exists, fn (Builder $query) => $query->whereKeyNot($carrier->id))
                ->exists();

            if ($nameTaken) {
                throw ValidationException::withMessages(['name' => __('A carrier with this name already exists in this country.')]);
            }

            $carrier->fill(Arr::only($data, ['name', 'phone', 'website']));
            // An omitted country means none, the same group the uniqueness checks searched.
            $carrier->country_id = $data['country_id'] ?? null;
            $carrier->save();
        });

        return redirect('/carrier')->with(['status' => 'success', 'message' => __('Carrier saved successfully')]);
    }
}
