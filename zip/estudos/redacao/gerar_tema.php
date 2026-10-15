<?php

session_start();

header(
    'Content-Type: application/json; charset=utf-8'
);


// =========================================================
// RESPOSTA JSON
// =========================================================

function foagResponder(
    int $status,
    array $dados
): void {

    http_response_code(
        $status
    );

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}


// =========================================================
// LOGIN
// =========================================================

if (
    empty(
        $_SESSION[
            'codigo_usuario'
        ]
    )
) {

    foagResponder(
        401,
        [
            'sucesso' => false,
            'mensagem' =>
                'Usuário não autenticado.'
        ]
    );
}


// =========================================================
// MÉTODO
// =========================================================

if (
    $_SERVER[
        'REQUEST_METHOD'
    ] !== 'POST'
) {

    foagResponder(
        405,
        [
            'sucesso' => false,
            'mensagem' =>
                'Método não permitido.'
        ]
    );
}


// =========================================================
// CHAVE DA OPENAI
// =========================================================
//
// A chave NÃO fica neste arquivo.
// No XAMPP ela pode vir do SetEnv do Apache.
//

$apiKey =
    $_SERVER[
        'OPENAI_API_KEY'
    ]
    ?? getenv(
        'OPENAI_API_KEY'
    )
    ?: null;

if (
    !$apiKey &&
    function_exists(
        'apache_getenv'
    )
) {

    $apiKey =
        apache_getenv(
            'OPENAI_API_KEY'
        );
}

$apiKey =
    is_string(
        $apiKey
    )
        ? trim(
            $apiKey
        )
        : '';

if (
    $apiKey === ''
) {

    foagResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'A chave da OpenAI não foi encontrada pelo servidor.'
        ]
    );
}


// =========================================================
// CURL
// =========================================================

if (
    !function_exists(
        'curl_init'
    )
) {

    foagResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'A extensão cURL do PHP não está habilitada.'
        ]
    );
}


// =========================================================
// DADOS RECEBIDOS
// =========================================================

$input =
    file_get_contents(
        'php://input'
    );

$dados =
    json_decode(
        $input ?: '{}',
        true
    );

if (
    !is_array(
        $dados
    )
) {

    $dados =
        [];
}

$tipo =
    trim(
        (string) (
            $dados[
                'tipo'
            ]
            ?? 'enem'
        )
    );

$temaAnterior =
    trim(
        (string) (
            $dados[
                'evitar_tema'
            ]
            ?? ''
        )
    );

if (
    mb_strlen(
        $temaAnterior
    ) > 300
) {

    $temaAnterior =
        mb_substr(
            $temaAnterior,
            0,
            300
        );
}


// =========================================================
// EVITAR CLIQUES REPETIDOS ACIDENTAIS
// =========================================================

$agora =
    microtime(
        true
    );

$ultimaGeracao =
    (float) (
        $_SESSION[
            'foag_ultima_geracao_tema'
        ]
        ?? 0
    );

if (
    $ultimaGeracao > 0 &&
    (
        $agora -
        $ultimaGeracao
    ) < 2
) {

    foagResponder(
        429,
        [
            'sucesso' => false,
            'mensagem' =>
                'Aguarde um instante antes de gerar outro tema.'
        ]
    );
}

$_SESSION[
    'foag_ultima_geracao_tema'
] =
    $agora;


// =========================================================
// PROMPT
// =========================================================

$instrucao =
    'Você é o gerador de temas de redação do FOAG, '
    . 'uma plataforma educacional brasileira. '
    . 'Crie um único tema de redação em português do Brasil, '
    . 'no estilo de uma proposta dissertativo-argumentativa do ENEM. '
    . 'O tema deve ser claro, relevante para estudantes, socialmente pertinente, '
    . 'adequado ao contexto brasileiro e permitir argumentação por diferentes perspectivas. '
    . 'Evite temas excessivamente vagos, sensacionalistas, partidários, '
    . 'que peçam opinião política pessoal ou que dependam de fatos muito recentes. '
    . 'Não escreva uma redação, não forneça tese pronta, argumentos prontos '
    . 'nem proposta de intervenção pronta. '
    . 'O campo "contexto" deve apenas situar o problema em 1 ou 2 frases curtas, '
    . 'sem entregar a resposta ao estudante.';

$pedido =
    'Gere agora um novo tema aleatório';

if (
    mb_strtolower(
        $tipo
    ) === 'enem'
) {

    $pedido .=
        ' no estilo ENEM';
}

$pedido .=
    '.';

if (
    $temaAnterior !== ''
) {

    $pedido .=
        ' Não repita nem reformule de forma muito semelhante este tema anterior: "'
        . $temaAnterior
        . '".';
}


// =========================================================
// PAYLOAD DA RESPONSES API
// =========================================================

$payload = [
    'model' =>
        'gpt-6-luna',

    'store' =>
        false,

    'reasoning' => [
        'effort' =>
            'none'
    ],

    'instructions' =>
        $instrucao,

    'input' =>
        $pedido,

    'max_output_tokens' =>
        180,

    'text' => [
        'format' => [
            'type' =>
                'json_schema',

            'name' =>
                'tema_redacao_foag',

            'strict' =>
                true,

            'schema' => [
                'type' =>
                    'object',

                'properties' => [
                    'tema' => [
                        'type' =>
                            'string'
                    ],

                    'contexto' => [
                        'type' =>
                            'string'
                    ]
                ],

                'required' => [
                    'tema',
                    'contexto'
                ],

                'additionalProperties' =>
                    false
            ]
        ]
    ]
];

$jsonPayload =
    json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

if (
    $jsonPayload === false
) {

    foagResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível preparar a solicitação para a IA.'
        ]
    );
}


// =========================================================
// CHAMADA OPENAI
// =========================================================

$ch =
    curl_init(
        'https://api.openai.com/v1/responses'
    );

curl_setopt_array(
    $ch,
    [
        CURLOPT_RETURNTRANSFER =>
            true,

        CURLOPT_POST =>
            true,

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer '
                . $apiKey
        ],

        CURLOPT_POSTFIELDS =>
            $jsonPayload,

        CURLOPT_CONNECTTIMEOUT =>
            10,

        CURLOPT_TIMEOUT =>
            45
    ]
);

$respostaBruta =
    curl_exec(
        $ch
    );

if (
    $respostaBruta === false
) {

    $erroCurl =
        curl_error(
            $ch
        );

    curl_close(
        $ch
    );

    foagResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível conectar à OpenAI. '
                . (
                    $erroCurl !== ''
                        ? $erroCurl
                        : 'Tente novamente.'
                )
        ]
    );
}

$status =
    (int) curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

curl_close(
    $ch
);

$resposta =
    json_decode(
        $respostaBruta,
        true
    );

if (
    !is_array(
        $resposta
    )
) {

    foagResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A OpenAI retornou uma resposta inválida.'
        ]
    );
}


// =========================================================
// ERROS DA API
// =========================================================

if (
    $status < 200 ||
    $status >= 300
) {

    $mensagemApi =
        trim(
            (string) (
                $resposta[
                    'error'
                ][
                    'message'
                ]
                ?? ''
            )
        );

    if (
        $status === 401
    ) {

        $mensagemApi =
            'A OpenAI recusou a chave da API. Verifique a configuração do servidor.';

    } elseif (
        $status === 429
    ) {

        $mensagemApi =
            'A OpenAI limitou temporariamente as solicitações ou o crédito disponível acabou.';

    } elseif (
        $mensagemApi === ''
    ) {

        $mensagemApi =
            'A OpenAI não conseguiu gerar o tema agora.';
    }

    foagResponder(
        $status >= 400 &&
        $status <= 599
            ? $status
            : 502,

        [
            'sucesso' => false,
            'mensagem' =>
                $mensagemApi
        ]
    );
}


// =========================================================
// EXTRAIR OUTPUT_TEXT
// =========================================================

$texto =
    '';

foreach (
    $resposta[
        'output'
    ]
    ?? []
    as $item
) {

    if (
        (
            $item[
                'type'
            ]
            ?? ''
        ) !== 'message'
    ) {

        continue;
    }

    foreach (
        $item[
            'content'
        ]
        ?? []
        as $conteudo
    ) {

        if (
            (
                $conteudo[
                    'type'
                ]
                ?? ''
            ) === 'output_text'
        ) {

            $texto .=
                (string) (
                    $conteudo[
                        'text'
                    ]
                    ?? ''
                );
        }
    }
}

$texto =
    trim(
        $texto
    );

if (
    $texto === ''
) {

    foagResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A IA não retornou um tema. Tente novamente.'
        ]
    );
}


// =========================================================
// DECODIFICAR JSON GERADO
// =========================================================

$temaGerado =
    json_decode(
        $texto,
        true
    );

if (
    !is_array(
        $temaGerado
    )
) {

    foagResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A IA retornou o tema em um formato inesperado. Tente novamente.'
        ]
    );
}

$tema =
    trim(
        (string) (
            $temaGerado[
                'tema'
            ]
            ?? ''
        )
    );

$contexto =
    trim(
        (string) (
            $temaGerado[
                'contexto'
            ]
            ?? ''
        )
    );

if (
    $tema === ''
) {

    foagResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A IA não retornou um tema válido. Tente novamente.'
        ]
    );
}


// =========================================================
// LIMITES DE SEGURANÇA DA INTERFACE
// =========================================================

if (
    mb_strlen(
        $tema
    ) > 220
) {

    $tema =
        mb_substr(
            $tema,
            0,
            220
        );
}

if (
    mb_strlen(
        $contexto
    ) > 600
) {

    $contexto =
        mb_substr(
            $contexto,
            0,
            600
        );
}


// =========================================================
// SUCESSO
// =========================================================

foagResponder(
    200,
    [
        'sucesso' =>
            true,

        'tema' =>
            $tema,

        'contexto' =>
            $contexto
    ]
);
