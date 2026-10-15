<?php
session_start();

header(
    'Content-Type: application/json; charset=utf-8'
);

if (
    empty(
        $_SESSION[
            'codigo_usuario'
        ]
    )
) {
    http_response_code(
        401
    );

    echo json_encode(
        [
            'sucesso' => false,
            'mensagem' =>
                'Usuário não autenticado.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if (
    $_SERVER[
        'REQUEST_METHOD'
    ] !== 'POST'
) {
    http_response_code(
        405
    );

    echo json_encode(
        [
            'sucesso' => false,
            'mensagem' =>
                'Método não permitido.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

$codigoUsuario =
    $_SESSION[
        'codigo_usuario'
    ];

$pastaUsuario =
    __DIR__
    . '/../../json/usuarios/'
    . $codigoUsuario;

if (
    !is_dir(
        $pastaUsuario
    )
) {
    http_response_code(
        404
    );

    echo json_encode(
        [
            'sucesso' => false,
            'mensagem' =>
                'Pasta do usuário não encontrada.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

$payload =
    json_decode(
        file_get_contents(
            'php://input'
        ),
        true
    );

if (
    !is_array(
        $payload
    )
) {
    http_response_code(
        400
    );

    echo json_encode(
        [
            'sucesso' => false,
            'mensagem' =>
                'Dados inválidos.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

$id =
    trim(
        (string) (
            $payload['id']
            ?? ''
        )
    );

$modoTema =
    trim(
        (string) (
            $payload['modo_tema']
            ?? 'manual'
        )
    );

if (
    !in_array(
        $modoTema,
        [
            'manual',
            'ai'
        ],
        true
    )
) {
    $modoTema =
        'manual';
}

$contextoTema =
    trim(
        (string) (
            $payload['contexto_tema']
            ?? ''
        )
    );

$tema =
    trim(
        (string) (
            $payload['tema']
            ?? ''
        )
    );

$titulo =
    trim(
        (string) (
            $payload['titulo']
            ?? ''
        )
    );

$texto =
    trim(
        (string) (
            $payload['texto']
            ?? ''
        )
    );

if (
    $tema === '' &&
    $titulo === '' &&
    $texto === ''
) {
    http_response_code(
        400
    );

    echo json_encode(
        [
            'sucesso' => false,
            'mensagem' =>
                'Não há conteúdo para salvar.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if (
    mb_strlen(
        $tema
    ) > 220
    ||
    mb_strlen(
        $titulo
    ) > 120
    ||
    mb_strlen(
        $texto
    ) > 12000
) {
    http_response_code(
        400
    );

    echo json_encode(
        [
            'sucesso' => false,
            'mensagem' =>
                'O rascunho ultrapassa o limite permitido.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

$arquivo = $pastaUsuario . '/redacoes.json';
require_once __DIR__ . '/../../includes/foag_redacao_mysql.php';
try {
    $rascunho=foag_red_salvar_rascunho((string)$codigoUsuario,$arquivo,[
        'id'=>$id, 'modo_tema'=>$modoTema, 'contexto_tema'=>$contextoTema,
        'tema'=>$tema, 'titulo'=>$titulo, 'texto'=>$texto
    ]);
    echo json_encode([
        'sucesso'=>true,
        'mensagem'=>'Rascunho salvo com sucesso.',
        'rascunho'=>$rascunho
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $erro) {
    error_log('FOAG Redacao: salvar rascunho: '.$erro->getMessage());
    http_response_code(500);
    echo json_encode([
        'sucesso'=>false,
        'mensagem'=>'Não foi possível salvar o rascunho no banco. Nenhuma alteração foi confirmada.'
    ], JSON_UNESCAPED_UNICODE);
}
