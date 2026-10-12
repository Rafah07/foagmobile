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

$arquivo =
    $pastaUsuario
    . '/redacoes.json';

$data = [
    'rascunhos' => []
];

if (
    file_exists(
        $arquivo
    )
) {
    $atual =
        json_decode(
            file_get_contents(
                $arquivo
            ),
            true
        );

    if (
        is_array(
            $atual
        )
    ) {
        $data =
            $atual;
    }
}

if (
    !isset(
        $data[
            'rascunhos'
        ]
    )
    ||
    !is_array(
        $data[
            'rascunhos'
        ]
    )
) {
    $data[
        'rascunhos'
    ] = [];
}

$agora =
    date(
        'Y-m-d H:i:s'
    );

$indice =
    null;

if (
    $id !== ''
) {
    foreach (
        $data[
            'rascunhos'
        ]
        as
        $i =>
        $rascunho
    ) {
        if (
            (
                $rascunho[
                    'id'
                ]
                ?? ''
            ) === $id
        ) {
            $indice =
                $i;

            break;
        }
    }
}

if (
    $indice === null
) {
    try {
        $id =
            'RED_'
            . strtoupper(
                bin2hex(
                    random_bytes(
                        5
                    )
                )
            );

    } catch (
        Exception
        $e
    ) {
        $id =
            'RED_'
            . strtoupper(
                uniqid()
            );
    }

    $rascunho = [
        'id' =>
            $id,

        'modo_tema' =>
            $modoTema,

        'tema' =>
            $tema,

        'contexto_tema' =>
            $contextoTema,

        'titulo' =>
            $titulo,

        'texto' =>
            $texto,

        'criado_em' =>
            $agora,

        'atualizado_em' =>
            $agora
    ];

    array_unshift(
        $data[
            'rascunhos'
        ],
        $rascunho
    );

} else {
    $rascunho =
        $data[
            'rascunhos'
        ][
            $indice
        ];

    $rascunho[
        'modo_tema'
    ] = $modoTema;

    $rascunho[
        'tema'
    ] = $tema;

    $rascunho[
        'contexto_tema'
    ] = $contextoTema;

    $rascunho[
        'titulo'
    ] = $titulo;

    $rascunho[
        'texto'
    ] = $texto;

    $rascunho[
        'atualizado_em'
    ] = $agora;

    $data[
        'rascunhos'
    ][
        $indice
    ] = $rascunho;
}

$data[
    'rascunhos'
] =
    array_slice(
        $data[
            'rascunhos'
        ],
        0,
        30
    );

$json =
    json_encode(
        $data,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

if (
    $json === false
    ||
    file_put_contents(
        $arquivo,
        $json,
        LOCK_EX
    ) === false
) {
    http_response_code(
        500
    );

    echo json_encode(
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível salvar o rascunho.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

echo json_encode(
    [
        'sucesso' => true,
        'mensagem' =>
            'Rascunho salvo com sucesso.',

        'rascunho' =>
            $rascunho
    ],
    JSON_UNESCAPED_UNICODE
);
