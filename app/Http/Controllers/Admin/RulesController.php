<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRulesRequest;
use App\Support\PlatformSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RulesController extends Controller
{
    public function edit(): View
    {
        return view('admin.rules.edit', ['groups' => PlatformSettings::form()]);
    }

    /** Saving needs the administrator's password (checked by UpdateRulesRequest). */
    public function update(UpdateRulesRequest $request): RedirectResponse
    {
        $values = [];

        foreach (PlatformSettings::definitions() as $key => $definition) {
            $values[$key] = $request->validated(PlatformSettings::field($key));
        }

        $changes = PlatformSettings::save($values, $request->user()->id);

        if ($changes === []) {
            return redirect()->route('admin.rules.edit')->with('status', 'Nothing was changed.');
        }

        $count = count($changes);

        return redirect()->route('admin.rules.edit')->with(
            'success',
            $count.' '.($count === 1 ? 'rule was' : 'rules were').' updated. The changes apply from now on, as described under each rule.'
        );
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validateWithBag('reset', [
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.required' => 'Enter your password to reset the rules.',
            'current_password.current_password' => 'That is not your password.',
        ]);

        $count = PlatformSettings::reset($request->user()->id);

        return redirect()->route('admin.rules.edit')->with(
            $count > 0 ? 'success' : 'status',
            $count > 0 ? 'Every rule is back to its default value.' : 'Every rule was already using its default value.'
        );
    }
}