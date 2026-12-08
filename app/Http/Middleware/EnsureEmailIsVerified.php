<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified as Base;
use Illuminate\Http\Request;

/**
 * Igual ao do Laravel, mas o super admin passa direto: ele é criado pelo
 * seeder com o e-mail da plataforma (SUPERADMIN_EMAIL), não pelo cadastro, e
 * nunca recebe o link de verificação. Sem isto, ao entrar no painel de um
 * estabelecimento ele caía em "Verifique seu e-mail".
 */
class EnsureEmailIsVerified extends Base
{
    public function handle($request, Closure $next, $redirectToRoute = null)
    {
        if ($request instanceof Request && $request->user()?->is_super_admin) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
