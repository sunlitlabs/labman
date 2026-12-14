<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\Signup;

class RegisterController extends Controller
{
    public function show(Signup $signup)
    {
        abort_unless($signup->allowed(), 404);

        return view('auth.register', ['needsApproval' => $signup->needsApproval()]);
    }

    public function store(Request $request, Signup $signup)
    {
        abort_unless($signup->allowed(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);
        $data['email'] = mb_strtolower($data['email']);

        try {
            $result = DB::transaction(function () use ($signup, $data) {
                $result = $signup->register($data);

                if (! $result->approved) {
                    $result->user->forceFill(['status' => User::STATUS_PENDING])->save();
                }

                return $result;
            });
        } catch (InvitationException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        if (! $result->approved) {
            return redirect()->route('login')->with('status', 'Account created. An administrator must approve it before you can sign in.');
        }

        return redirect()->to($result->url);
    }
}
