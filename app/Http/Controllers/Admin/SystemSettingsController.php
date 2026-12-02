<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSystemSettingsRequest;
use App\Support\SystemSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class SystemSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.system.edit', ['fields' => SystemSettings::form()]);
    }

    /** Saving needs the administrator's password (checked by UpdateSystemSettingsRequest). */
    public function update(UpdateSystemSettingsRequest $request): RedirectResponse
    {
        $values = [];

        foreach (SystemSettings::definitions() as $key => $definition) {
            $values[$key] = $request->validated(SystemSettings::field($key));
        }

        $changes = SystemSettings::save($values, $request->user()->id);

        if ($changes === []) {
            return redirect()->route('admin.system.edit')->with('status', 'Nothing was changed.');
        }

        $count = count($changes);

        return redirect()->route('admin.system.edit')->with(
            'success',
            $count.' '.($count === 1 ? 'setting was' : 'settings were').' updated. The change is already in effect.'
        );
    }
}