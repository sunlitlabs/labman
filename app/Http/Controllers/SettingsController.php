<?php

namespace App\Http\Controllers;

use App\Config\ConfigException;
use App\Config\YamlConfig;
use App\Domain\SettingsInput;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Sunlit\Foundation\Invitations\Invitations;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    /** General settings. Read-only for non-admins who are allowed to see the screen (the view disables the form). */
    public function general()
    {
        return view('settings.general', ['values' => Settings::all()]);
    }

    public function access()
    {
        return view('settings.access', ['values' => Settings::all(), 'levels' => config('labman.visibility_levels')]);
    }

    public function data()
    {
        return view('settings.data');
    }

    /**
     * Each settings page saves only its own fields (`section`), merged over the current settings.
     * Posting every field without a section (older clients, scripts) still works.
     */
    public function update(Request $request)
    {
        $sections = [
            'general' => ['title', 'check_interval', 'timeout', 'icons'],
            'ssh' => ['ssh_user', 'run_user', 'ssh_target'],
            'access' => ['registration_mode', 'visibility'],
        ];

        $section = $request->input('section');
        $rules = SettingsInput::rules();

        if (isset($sections[$section])) {
            $rules = array_filter($rules, fn ($key) => in_array(explode('.', $key)[0], $sections[$section], true), ARRAY_FILTER_USE_KEY);
        }

        // Who may invite is the package's setting; it sits on the Access page next to who may register.
        $invite = $section === 'access' && $request->has('inviters') ? $request->validate([
            'inviters' => ['required', Rule::in([Invitations::ADMINS, Invitations::MEMBERS])],
            'invite_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]) : null;

        SettingsInput::update($request->validate($rules));

        if ($invite !== null) {
            app(Invitations::class)->setInviters($invite['inviters']);
            app(Invitations::class)->setLimit((int) ($invite['invite_limit'] ?? 0));
        }

        return redirect()->route(['access' => 'settings.access', 'ssh' => 'machines.access'][$section] ?? 'settings.index')->with('status', 'Settings saved.');
    }
    public function import(Request $request)
    {
        $request->validate([
            'yaml' => ['nullable', 'string', 'max:500000'],
            'yaml_file' => ['nullable', 'file', 'max:512'],
        ]);

        $yaml = $request->file('yaml_file')?->get() ?: (string) $request->input('yaml', '');

        if (trim($yaml) === '') {
            throw ValidationException::withMessages(['yaml' => 'Paste some YAML or choose a file.']);
        }

        try {
            $config = YamlConfig::parse($yaml);
        } catch (ConfigException $e) {
            throw ValidationException::withMessages(['yaml' => $e->errors]);
        }

        $result = YamlConfig::import($config, $request->boolean('replace'));

        return redirect()->route('settings.data')->with('status', sprintf(
            'Imported %d server(s) and %d service(s)%s.',
            $result['servers'], $result['services'], $result['removed'] ? "; removed {$result['removed']} not in the file" : '',
        ));
    }

    public function export(Request $request)
    {
        return response(YamlConfig::export($request->boolean('suggest_domains')), 200, [
            'Content-Type' => 'application/x-yaml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="labman.yml"',
        ]);
    }
}
