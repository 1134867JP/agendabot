<?php

namespace App\Http\Controllers;

use App\Services\ErroFrontendService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Recebe erros de JavaScript do navegador (painel, login e página pública). */
class ErroFrontendController extends Controller
{
    public function store(Request $request, ErroFrontendService $erros): Response
    {
        // navigator.sendBeacon manda text/plain: lê o JSON do corpo nesse caso também.
        $dados = $request->isJson() ? $request->all() : (json_decode($request->getContent(), true) ?: []);

        $validador = validator($dados, [
            'origem' => ['required', 'in:react,janela,promessa'],
            'mensagem' => ['required', 'string', 'max:2000'],
            'stack' => ['nullable', 'string', 'max:20000'],
            'componente_stack' => ['nullable', 'string', 'max:20000'],
            'url' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validador->fails()) {
            return response()->noContent(422);
        }

        $tenantId = $request->user() ? (session('tenant_id') ?: null) : null;
        $erros->registrar($validador->validated(), $tenantId ? (int) $tenantId : null, $request->user()?->id, $request->userAgent());

        return response()->noContent();
    }
}
