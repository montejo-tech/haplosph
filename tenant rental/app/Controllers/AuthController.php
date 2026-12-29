<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

final class AuthController
{
    private const MESSAGES = [
        'invalid' => 'The email or password is incorrect.',
        'throttled' => 'Too many failed sign-ins. Wait 15 minutes and try again.',
        'disabled' => 'This account is disabled. Ask an administrator.',
        'demo_blocked' => 'Demo accounts cannot be used in production.',
        'no_organization' => 'This account is not linked to an organization yet.',
    ];

    public function showLogin(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(url('/dashboard'));
        }

        return View::render('auth/login', ['title' => 'Sign in', 'error' => null, 'oldEmail' => ''], 'layouts/guest');
    }

    public function login(Request $request): Response
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $oldEmail = (string) $request->input('email', '');
        if ($validator->fails()) {
            return View::render('auth/login', [
                'title' => 'Sign in',
                'error' => 'Enter your email address and password.',
                'oldEmail' => $oldEmail,
            ], 'layouts/guest', 422);
        }

        $result = Auth::attempt($oldEmail, (string) $request->input('password', ''), $request->ip());
        if ($result !== 'ok') {
            return View::render('auth/login', [
                'title' => 'Sign in',
                'error' => self::MESSAGES[$result] ?? 'Sign-in failed.',
                'oldEmail' => $oldEmail,
            ], 'layouts/guest', $result === 'throttled' ? 429 : 401);
        }

        Session::flash('success', 'Welcome back, '.Auth::user()['name'].'.');

        return Response::redirect(url('/dashboard'));
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        Session::flash('success', 'You have signed out.');

        return Response::redirect(url('/login'));
    }
}
