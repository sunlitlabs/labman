<?php

namespace App\Http\Controllers;

use App\Models\Credential;
use App\Support\Vault;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The vault: named logins and tokens that connections use. Secrets go in and are never shown again. */
class VaultController extends Controller
{
    public function index()
    {
        return view('vault.index', ['credentials' => Credential::query()->orderBy('name')->get(), 'uses' => Vault::uses()]);
    }

    public function create()
    {
        return view('vault.form', ['credential' => new Credential]);
    }

    public function store(Request $request)
    {
        $credential = Credential::create($this->data($request, null));

        return $request->expectsJson()
            ? response()->json(['id' => $credential->id, 'name' => $credential->name, 'username' => $credential->username], 201)
            : redirect()->route('vault.index')->with('status', "Saved '{$credential->name}'.");
    }

    public function edit(Credential $credential)
    {
        return view('vault.form', ['credential' => $credential]);
    }

    public function update(Request $request, Credential $credential)
    {
        $credential->update($this->data($request, $credential));

        return redirect()->route('vault.index')->with('status', "Saved '{$credential->name}'.");
    }

    public function destroy(Credential $credential)
    {
        $uses = Vault::uses()[$credential->id] ?? [];
        if ($uses !== []) {
            return redirect()->route('vault.index')->withErrors(['vault' => "'{$credential->name}' is in use by ".implode(', ', $uses).'. Choose another credential there first.']);
        }
        $credential->delete();

        return redirect()->route('vault.index')->with('status', "Deleted '{$credential->name}'.");
    }

    /** @return array<string, string|null> */
    private function data(Request $request, ?Credential $credential): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('credentials', 'name')->ignore($credential?->id)],
            'username' => ['nullable', 'string', 'max:255'],
            'secret' => [$credential ? 'nullable' : 'required', 'string', 'max:4000'],
        ]);
        if (blank($data['secret'] ?? null)) {
            unset($data['secret']); // blank keeps the saved one
        }
        $data['username'] = $data['username'] ?? null;

        return $data;
    }
}
