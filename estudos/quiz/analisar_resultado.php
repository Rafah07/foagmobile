<?php

session_start();

header(
    'Content-Type: application/json; charset=utf-8'
);

function foagAnaliseResponder(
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

if (
    empty(
        $_SESSION[
            'codigo_usuario'
        ]
    )
) {

    foagAnaliseResponder(
        401,
        [
            'sucesso' => false,
            'mensagem' =>
                'Usuário não autenticado.'
        ]
    );
}

if (
    $_SERVER[
        'REQUEST_METHOD'
    ] !== 'POST'
) {

    foagAnaliseResponder(
        405,
        [
            'sucesso' => false,
            'mensagem' =>
                'Método não permitido.'
        ]
    );
}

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

    foagAnaliseResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'A chave da OpenAI não foi encontrada pelo servidor.'
        ]
    );
}

if (
    !function_exists(
        'curl_init'
    )
) {

    foagAnaliseResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'A extensão cURL do PHP não está habilitada.'
        ]
    );
}

$dados =
    json_decode(
        file_get_contents(
            'php://input'
        ) ?: '{}',
        true
    );

if (
    !is_array(
        $dados
    )
) {

    foagAnaliseResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Dados inválidos.'
        ]
    );
}

$total =
    max(
        0,
        min(
            20,
            (int) (
                $dados[
                    'total'
                ]
                ?? 0
            )
        )
    );

$acertos =
    max(
        0,
        min(
            $total,
            (int) (
                $dados[
                    'acertos'
                ]
                ?? 0
            )
        )
    );

$errosRecebidos =
    $dados[
        'erros'
    ]
    ?? [];

$acertosTopicosRecebidos =
    $dados[
        'acertos_por_topico'
    ]
    ?? [];

if (
    !is_array(
        $errosRecebidos
    )
) {

    $errosRecebidos =
        [];
}

if (
    !is_array(
        $acertosTopicosRecebidos
    )
) {

    $acertosTopicosRecebidos =
        [];
}

$erros =
    [];

foreach (
    array_slice(
        $errosRecebidos,
        0,
        20
    )
    as $item
) {

    if (
        !is_array(
            $item
        )
    ) {

        continue;
    }

    $registro = [
        'topico' =>
            mb_substr(
                trim(
                    (string) (
                        $item[
                            'topico'
                        ]
                        ?? 'Conteúdo selecionado'
                    )
                ),
                0,
                180
            ),

        'pergunta' =>
            mb_substr(
                trim(
                    (string) (
                        $item[
                            'pergunta'
                        ]
                        ?? ''
                    )
                ),
                0,
                900
            ),

        'resposta_marcada' =>
            mb_substr(
                trim(
                    (string) (
                        $item[
                            'resposta_marcada'
                        ]
                        ?? ''
                    )
                ),
                0,
                700
            ),

        'resposta_correta' =>
            mb_substr(
                trim(
                    (string) (
                        $item[
                            'resposta_correta'
                        ]
                        ?? ''
                    )
                ),
                0,
                700
            ),

        'explicacao' =>
            mb_substr(
                trim(
                    (string) (
                        $item[
                            'explicacao'
                        ]
                        ?? ''
                    )
                ),
                0,
                1000
            )
    ];

    if (
        $registro[
            'pergunta'
        ] !== ''
    ) {

        $erros[] =
            $registro;
    }
}

$acertosTopicos =
    [];

foreach (
    array_slice(
        $acertosTopicosRecebidos,
        0,
        20
    )
    as $topico
) {

    $valor =
        mb_substr(
            trim(
                (string) $topico
            ),
            0,
            180
        );

    if (
        $valor !== ''
    ) {

        $acertosTopicos[] =
            $valor;
    }
}

if (
    count(
        $erros
    ) === 0
) {

    foagAnaliseResponder(
        200,
        [
            'sucesso' => true,
            'analise' => [
                'resumo' =>
                    'Você acertou todas as questões desta tentativa e demonstrou bom domínio do conteúdo selecionado.',

                'erros' =>
                    'Não apareceu um padrão de erro nesta rodada.',

                'melhorar' =>
                    'Para confirmar o domínio, faça outro quiz com dificuldade maior ou selecione conteúdos diferentes da mesma matéria.',

                'foco' =>
                    'Consolidação, aplicação e questões mais difíceis.'
            ]
        ]
    );
}

$entrada = [
    'total_questoes' =>
        $total,

    'acertos' =>
        $acertos,

    'erros' =>
        count(
            $erros
        ),

    'questoes_erradas' =>
        $erros,

    'topicos_acertados' =>
        $acertosTopicos
];

$instrucoes =
    'Você é o tutor de revisão do FOAG. '
    . 'Analise somente os dados do quiz enviados. '
    . 'Não reavalie se a questão estava correta ou errada: confie no gabarito fornecido. '
    . 'Seu objetivo é escrever um diagnóstico CURTO e útil sobre o padrão dos erros do estudante. '
    . 'Não diga apenas "estude mais". '
    . 'Explique se os erros sugerem confusão entre conceitos, dificuldade de lembrar definições, interpretação, aplicação ou outro padrão observável. '
    . 'Se houver poucos erros, não generalize demais: diga que a evidência é limitada e foque nos tópicos concretos. '
    . 'Se houver vários erros no mesmo tópico, coloque esse tópico como prioridade. '
    . 'A orientação de melhoria deve ser prática, por exemplo: revisar uma diferença específica, explicar com palavras próprias, refazer questões, criar flashcards ou comparar conceitos. '
    . 'O campo foco deve ser uma frase curta com no máximo três prioridades. '
    . 'Seja direto, pedagógico e escreva em português do Brasil.';

$schema = [
    'type' =>
        'object',

    'properties' => [
        'resumo' => [
            'type' =>
                'string'
        ],

        'erros' => [
            'type' =>
                'string'
        ],

        'melhorar' => [
            'type' =>
                'string'
        ],

        'foco' => [
            'type' =>
                'string'
        ]
    ],

    'required' => [
        'resumo',
        'erros',
        'melhorar',
        'foco'
    ],

    'additionalProperties' =>
        false
];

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
        $instrucoes,

    'input' =>
        json_encode(
            $entrada,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        ),

    'max_output_tokens' =>
        420,

    'text' => [
        'verbosity' =>
            'low',

        'format' => [
            'type' =>
                'json_schema',

            'name' =>
                'analise_resultado_quiz_foag',

            'strict' =>
                true,

            'schema' =>
                $schema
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

    foagAnaliseResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível preparar a análise.'
        ]
    );
}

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

    $erro =
        curl_error(
            $ch
        );

    curl_close(
        $ch
    );

    foagAnaliseResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                $erro !== ''
                    ? $erro
                    : 'Não foi possível conectar à OpenAI.'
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

    foagAnaliseResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A OpenAI retornou uma resposta inválida.'
        ]
    );
}

if (
    $status < 200 ||
    $status >= 300
) {

    foagAnaliseResponder(
        $status >= 400 &&
        $status <= 599
            ? $status
            : 502,

        [
            'sucesso' => false,
            'mensagem' =>
                trim(
                    (string) (
                        $resposta[
                            'error'
                        ][
                            'message'
                        ]
                        ?? 'Não foi possível gerar a análise.'
                    )
                )
        ]
    );
}

$outputText =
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

            $outputText .=
                (string) (
                    $conteudo[
                        'text'
                    ]
                    ?? ''
                );
        }
    }
}

$analise =
    json_decode(
        trim(
            $outputText
        ),
        true
    );

if (
    !is_array(
        $analise
    )
) {

    foagAnaliseResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A análise veio em um formato inesperado.'
        ]
    );
}

foreach (
    [
        'resumo',
        'erros',
        'melhorar',
        'foco'
    ]
    as $campo
) {

    $analise[
        $campo
    ] =
        mb_substr(
            trim(
                (string) (
                    $analise[
                        $campo
                    ]
                    ?? ''
                )
            ),
            0,
            700
        );
}

foagAnaliseResponder(
    200,
    [
        'sucesso' =>
            true,

        'analise' =>
            $analise
    ]
);
