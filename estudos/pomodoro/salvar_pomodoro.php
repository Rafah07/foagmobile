<?php

session_start();
// FOAG MySQL - Estudos 6A (mantem JSON como espelho temporario).
require_once __DIR__ . '/../../includes/foag_estudos_documentos.php';


header(
    'Content-Type: application/json; charset=utf-8'
);


// ==========================================
// VERIFICAR LOGIN
// ==========================================

if (
    empty(
        $_SESSION['codigo_usuario']
    )
) {

    http_response_code(401);

    echo json_encode([
        'sucesso' => false,
        'mensagem' =>
            'Usuário não autenticado.'
    ]);

    exit;
}


$codigoUsuario =
    $_SESSION['codigo_usuario'];


// ==========================================
// RECEBER DADOS
// ==========================================

$entrada =
    json_decode(
        file_get_contents(
            'php://input'
        ),
        true
    );


if (!is_array($entrada)) {

    http_response_code(400);

    echo json_encode([
        'sucesso' => false,
        'mensagem' =>
            'Dados inválidos.'
    ]);

    exit;
}


// ==========================================
// PASTA DO USUÁRIO
// ==========================================

$pastaUsuario =
    __DIR__ .
    '/../../json/usuarios/' .
    $codigoUsuario;


if (!is_dir($pastaUsuario)) {

    http_response_code(404);

    echo json_encode([
        'sucesso' => false,
        'mensagem' =>
            'Pasta do usuário não encontrada.'
    ]);

    exit;
}


$arquivoPomodoro =
    $pastaUsuario .
    '/pomodoro.json';


// ==========================================
// DADOS ANTERIORES
// ==========================================

$dadosAnteriores = [
    'disciplines' => ['Geral'],
    'sessions' => [],
    'goals' => []
];


if (
    file_exists(
        $arquivoPomodoro
    )
) {

    $conteudoAnterior =
        foag_est_ler_texto($codigoUsuario, 'pomodoro', $arquivoPomodoro);


    if (
        $conteudoAnterior !== false
    ) {

        $jsonAnterior =
            json_decode(
                $conteudoAnterior,
                true
            );


        if (
            is_array(
                $jsonAnterior
            )
        ) {

            $dadosAnteriores =
                $jsonAnterior;
        }
    }
}


// ==========================================
// NORMALIZAR DADOS
// ==========================================

if (
    !isset(
        $entrada['sessions']
    ) ||
    !is_array(
        $entrada['sessions']
    )
) {

    $entrada['sessions'] = [];
}


if (
    !isset(
        $entrada['disciplines']
    ) ||
    !is_array(
        $entrada['disciplines']
    )
) {

    $entrada['disciplines'] = [
        'Geral'
    ];
}


if (
    !isset(
        $entrada['goals']
    ) ||
    !is_array(
        $entrada['goals']
    )
) {

    $entrada['goals'] = [];
}


// ==========================================
// SALVAR POMODORO
// ==========================================

$salvou =
    foag_est_salvar_texto($codigoUsuario, 'pomodoro', $arquivoPomodoro,

        json_encode(
            $entrada,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        ),

        LOCK_EX
    );


if ($salvou === false) {

    http_response_code(500);

    echo json_encode([
        'sucesso' => false,
        'mensagem' =>
            'Não foi possível salvar o Pomodoro.'
    ]);

    exit;
}


// ==========================================
// CARREGAR SISTEMA DE ESTRELAS
// ==========================================

require_once(
    __DIR__ .
    '/../../estrelas/adicionar_estrelas.php'
);


// ==========================================
// PROCESSAR ESTRELAS
// ==========================================

$resultadoEstrelas =
    processarEstrelasPomodoro(
        $codigoUsuario,
        $dadosAnteriores,
        $entrada
    );


// ==========================================
// PEGAR TOTAL DE ESTRELAS
// ==========================================

$pontos =
    carregarPontos(
        $codigoUsuario
    );


// ==========================================
// RESPOSTA
// ==========================================

echo json_encode(
    [
        'sucesso' => true,

        'mensagem' =>
            'Pomodoro salvo com sucesso.',

        'estrelas' =>
            $pontos['estrelas']
            ?? 0,

        'estrelas_sessoes' =>
            $resultadoEstrelas[
                'estrelas_sessoes'
            ]
            ?? 0,

        'estrelas_bonus' =>
            $resultadoEstrelas[
                'estrelas_bonus'
            ]
            ?? 0,

        'limite_diario_atingido' =>
            $resultadoEstrelas[
                'limite_diario_atingido'
            ]
            ?? false,

        'sessoes_premiadas_hoje' =>
            $resultadoEstrelas[
                'sessoes_premiadas_hoje'
            ]
            ?? 0
    ],

    JSON_UNESCAPED_UNICODE
);