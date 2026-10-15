<?php

session_start();

header(
    'Content-Type: application/json; charset=utf-8'
);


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


function foagApiKey(): string {

    $apiKey =
        $_SERVER[
            'OPENAI_API_KEY'
        ]
        ?? getenv(
            'OPENAI_API_KEY'
        )
        ?: '';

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

    return is_string(
        $apiKey
    )
        ? trim(
            $apiKey
        )
        : '';
}


function foagChamarOpenAI(
    string $apiKey,
    array $payload,
    int $timeout = 90
): array {

    $json =
        json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );

    if (
        $json === false
    ) {

        throw new Exception(
            'Não foi possível preparar a solicitação para a IA.'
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
                $json,

            CURLOPT_CONNECTTIMEOUT =>
                10,

            CURLOPT_TIMEOUT =>
                $timeout
        ]
    );

    $raw =
        curl_exec(
            $ch
        );

    if (
        $raw === false
    ) {

        $erro =
            curl_error(
                $ch
            );

        curl_close(
            $ch
        );

        throw new Exception(
            'Não foi possível conectar à OpenAI. '
            . (
                $erro !== ''
                    ? $erro
                    : 'Tente novamente.'
            )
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

    $data =
        json_decode(
            $raw,
            true
        );

    if (
        !is_array(
            $data
        )
    ) {

        throw new Exception(
            'A OpenAI retornou uma resposta inválida.'
        );
    }

    if (
        $status < 200 ||
        $status >= 300
    ) {

        $mensagem =
            trim(
                (string) (
                    $data[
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

            $mensagem =
                'A OpenAI recusou a chave da API.';

        } elseif (
            $status === 429
        ) {

            $mensagem =
                'O limite da API foi atingido temporariamente ou os créditos disponíveis acabaram.';

        } elseif (
            $status >= 500
        ) {

            $mensagem =
                'A OpenAI está temporariamente indisponível.';
        }

        throw new Exception(
            $mensagem !== ''
                ? $mensagem
                : 'Não foi possível concluir a geração.'
        );
    }

    return $data;
}


function foagOutputText(
    array $response
): string {

    $text =
        '';

    foreach (
        $response[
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
            as $content
        ) {

            if (
                (
                    $content[
                        'type'
                    ]
                    ?? ''
                ) === 'refusal'
            ) {

                throw new Exception(
                    'A IA não conseguiu gerar este baralho. Tente outro conteúdo.'
                );
            }

            if (
                (
                    $content[
                        'type'
                    ]
                    ?? ''
                ) === 'output_text'
            ) {

                $text .=
                    (string) (
                        $content[
                            'text'
                        ]
                        ?? ''
                    );
            }
        }
    }

    return trim(
        $text
    );
}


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

$apiKey =
    foagApiKey();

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


$input =
    json_decode(
        file_get_contents(
            'php://input'
        ) ?: '{}',
        true
    );

if (
    !is_array(
        $input
    )
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Dados inválidos.'
        ]
    );
}


$materia =
    trim(
        (string) (
            $input[
                'materia'
            ]
            ?? ''
        )
    );

$modo =
    trim(
        (string) (
            $input[
                'modo'
            ]
            ?? 'tema'
        )
    );

$tema =
    trim(
        (string) (
            $input[
                'tema'
            ]
            ?? ''
        )
    );

$quantidade =
    (int) (
        $input[
            'quantidade'
        ]
        ?? 15
    );

$dificuldade =
    trim(
        (string) (
            $input[
                'dificuldade'
            ]
            ?? 'medium'
        )
    );

$pesquisarWeb =
    !empty(
        $input[
            'pesquisar_web'
        ]
    );

$anotacoesRecebidas =
    $input[
        'anotacoes'
    ]
    ?? [];


if (
    $materia === ''
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Escolha uma matéria.'
        ]
    );
}

if (
    !in_array(
        $modo,
        [
            'tema',
            'anotacoes'
        ],
        true
    )
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Modo de geração inválido.'
        ]
    );
}

if (
    !in_array(
        $quantidade,
        [
            15,
            20,
            30,
            40
        ],
        true
    )
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Quantidade de cartões inválida.'
        ]
    );
}

if (
    !in_array(
        $dificuldade,
        [
            'easy',
            'medium',
            'hard',
            'mixed'
        ],
        true
    )
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Nível inválido.'
        ]
    );
}


$codigoUsuario =
    $_SESSION[
        'codigo_usuario'
    ];

$pastaUsuario =
    __DIR__
    . '/../../json/usuarios/'
    . $codigoUsuario;

$arquivoMaterias =
    $pastaUsuario
    . '/materias.json';

// Etapa 2C.2B — materia cadastrada no MySQL, sem depender do espelho JSON.
require_once __DIR__ . '/../../includes/foag_estudos_documentos.php';
try {
    $materiasData = foag_est_ler((string)$codigoUsuario, 'materias', $arquivoMaterias);
} catch (Throwable $erro) {
    error_log('[FOAG gerador flashcards materias MySQL] ' . $erro->getMessage());
    foagResponder(503, ['sucesso'=>false,'mensagem'=>'Não foi possível consultar suas matérias agora.']);
}
if (empty($materiasData['materias'])) {
    foagResponder(400, ['sucesso'=>false,'mensagem'=>'Nenhuma matéria foi cadastrada.']);
}

$materiaValida =
    false;

foreach (
    $materiasData[
        'materias'
    ]
    ?? []
    as $itemMateria
) {

    if (
        mb_strtolower(
            trim(
                (string) (
                    $itemMateria[
                        'nome'
                    ]
                    ?? ''
                )
            )
        )
        ===
        mb_strtolower(
            $materia
        )
    ) {

        $materiaValida =
            true;

        break;
    }
}

if (
    !$materiaValida
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'A matéria selecionada não existe mais.'
        ]
    );
}


$materialBase =
    '';

if (
    $modo ===
    'tema'
) {

    if (
        $tema === ''
    ) {

        foagResponder(
            400,
            [
                'sucesso' => false,
                'mensagem' =>
                    'Digite o conteúdo que deseja estudar.'
            ]
        );
    }

    if (
        mb_strlen(
            $tema
        ) > 500
    ) {

        foagResponder(
            400,
            [
                'sucesso' => false,
                'mensagem' =>
                    'O conteúdo digitado é muito grande.'
            ]
        );
    }

    $materialBase =
        "TEMA ESPECÍFICO:\n"
        . $tema;

} else {

    if (
        !is_array(
            $anotacoesRecebidas
        )
        ||
        count(
            $anotacoesRecebidas
        ) === 0
    ) {

        foagResponder(
            400,
            [
                'sucesso' => false,
                'mensagem' =>
                    'Selecione pelo menos uma anotação.'
            ]
        );
    }

    $anotacoes =
        [];

    $totalChars =
        0;

    foreach (
        array_slice(
            $anotacoesRecebidas,
            0,
            20
        )
        as $anotacao
    ) {

        if (
            !is_array(
                $anotacao
            )
        ) {

            continue;
        }

        $titulo =
            trim(
                (string) (
                    $anotacao[
                        'titulo'
                    ]
                    ?? 'Anotação'
                )
            );

        $texto =
            trim(
                (string) (
                    $anotacao[
                        'texto'
                    ]
                    ?? ''
                )
            );

        if (
            $texto === ''
        ) {

            continue;
        }

        $texto =
            mb_substr(
                $texto,
                0,
                7000
            );

        if (
            (
                $totalChars +
                mb_strlen(
                    $texto
                )
            ) > 45000
        ) {

            break;
        }

        $totalChars +=
            mb_strlen(
                $texto
            );

        $anotacoes[] =
            "### "
            . mb_substr(
                $titulo,
                0,
                180
            )
            . "\n"
            . $texto;
    }

    if (
        count(
            $anotacoes
        ) === 0
    ) {

        foagResponder(
            400,
            [
                'sucesso' => false,
                'mensagem' =>
                    'As anotações selecionadas estão vazias.'
            ]
        );
    }

    $materialBase =
        "ANOTAÇÕES DO ESTUDANTE:\n\n"
        . implode(
            "\n\n",
            $anotacoes
        );
}


$fontes =
    [];

$mapaFontes = [
    'BASE' => [
        'titulo' =>
            'Conteúdo-base do estudante',

        'url' =>
            ''
    ]
];

$resumoPesquisa =
    '';

if (
    $pesquisarWeb
) {

    $searchPayload = [
        'model' =>
            'gpt-6-luna',

        'store' =>
            false,

        'reasoning' => [
            'effort' =>
                'low'
        ],

        'tools' => [
            [
                'type' =>
                    'web_search'
            ]
        ],

        'tool_choice' =>
            'required',

        'include' => [
            'web_search_call.action.sources'
        ],

        'instructions' =>
            'Você é o pesquisador educacional do FOAG. '
            . 'Analise o conteúdo-base do estudante e pesquise informações confiáveis que ajudem a aprofundar exatamente o mesmo tema. '
            . 'Priorize fontes institucionais, governamentais, universitárias, científicas, museus, enciclopédias e materiais educacionais reconhecidos. '
            . 'Evite fóruns, redes sociais, conteúdo sensacionalista e páginas de opinião. '
            . 'Produza um resumo factual e compacto para servir de apoio à criação de flashcards. '
            . 'Não crie flashcards ainda. '
            . 'Se encontrar informação que contradiga o material do estudante, sinalize isso no resumo.',

        'input' =>
            "MATÉRIA: "
            . $materia
            . "\n\n"
            . $materialBase,

        'max_output_tokens' =>
            1400
    ];

    try {

        $searchResponse =
            foagChamarOpenAI(
                $apiKey,
                $searchPayload,
                70
            );

        $resumoPesquisa =
            foagOutputText(
                $searchResponse
            );

        $urlsVistas =
            [];

        foreach (
            $searchResponse[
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
                ) !==
                'web_search_call'
            ) {

                continue;
            }

            foreach (
                $item[
                    'action'
                ][
                    'sources'
                ]
                ?? []
                as $source
            ) {

                if (
                    !is_array(
                        $source
                    )
                ) {

                    continue;
                }

                $url =
                    trim(
                        (string) (
                            $source[
                                'url'
                            ]
                            ?? ''
                        )
                    );

                if (
                    $url === ''
                    ||
                    !preg_match(
                        '#^https?://#i',
                        $url
                    )
                    ||
                    isset(
                        $urlsVistas[
                            $url
                        ]
                    )
                ) {

                    continue;
                }

                $urlsVistas[
                    $url
                ] =
                    true;

                $fontes[] = [
                    'titulo' =>
                        mb_substr(
                            trim(
                                (string) (
                                    $source[
                                        'title'
                                    ]
                                    ?? parse_url(
                                        $url,
                                        PHP_URL_HOST
                                    )
                                )
                            ),
                            0,
                            220
                        ),

                    'url' =>
                        $url
                ];

                if (
                    count(
                        $fontes
                    ) >= 8
                ) {

                    break 2;
                }
            }
        }

        if (
            $resumoPesquisa === ''
            ||
            count(
                $fontes
            ) === 0
        ) {

            throw new Exception(
                'Não encontrei fontes suficientes para complementar o tema. Tente novamente ou desmarque a pesquisa na web.'
            );
        }

        foreach (
            $fontes
            as $indice =>
            $fonte
        ) {

            $mapaFontes[
                'F'
                . (
                    $indice + 1
                )
            ] =
                $fonte;
        }

    } catch (
        Exception $e
    ) {

        foagResponder(
            502,
            [
                'sucesso' => false,
                'mensagem' =>
                    $e->getMessage()
            ]
        );
    }
}


$idsFontes =
    array_keys(
        $mapaFontes
    );

$listaFontes =
    [];

foreach (
    $mapaFontes
    as $idFonte =>
    $fonte
) {

    if (
        $idFonte ===
        'BASE'
    ) {

        continue;
    }

    $listaFontes[] =
        $idFonte
        . ' | '
        . $fonte[
            'titulo'
        ]
        . ' | '
        . $fonte[
            'url'
        ];
}


$rotulosDificuldade = [
    'easy' =>
        'básico',

    'medium' =>
        'médio',

    'hard' =>
        'difícil',

    'mixed' =>
        'misto'
];


$instrucoes =
    'Você é o gerador de flashcards educacionais do FOAG. '
    . 'Crie um baralho realmente útil para revisão ativa e memorização. '
    . 'Cada cartão deve testar UMA ideia principal. '
    . 'Evite perguntas vagas, redundantes, excessivamente longas ou que possam ter várias respostas corretas. '
    . 'A pergunta deve ser autoexplicativa e fazer sentido fora da ordem dos cartões. '
    . 'A resposta deve ser direta, correta e suficientemente explicativa, normalmente em 1 a 3 frases. '
    . 'Varie os cartões entre definição, comparação, causa e consequência, aplicação, relação entre conceitos e recuperação de fatos importantes. '
    . 'Não transforme tudo em perguntas do tipo "o que é". '
    . 'Não repita o mesmo conceito com pequenas mudanças de palavras. '
    . 'Não crie pegadinhas. '
    . 'Escreva em português do Brasil. '
    . 'O nome do baralho deve ser curto, claro e ter no máximo 60 caracteres. '
    . 'A descrição deve resumir o objetivo do baralho em no máximo 180 caracteres. ';

if (
    $modo ===
    'anotacoes'
) {

    $instrucoes .=
        'As anotações do estudante são a referência principal. '
        . 'Preserve os conceitos relevantes que aparecem nelas e transforme-os em perguntas melhores para revisão. ';
}

if (
    $pesquisarWeb
) {

    $instrucoes .=
        'Você também recebeu uma pesquisa complementar na web. '
        . 'Use-a para corrigir, contextualizar e aprofundar o conteúdo sem fugir do tema. '
        . 'Quando um cartão usar informação complementar da pesquisa, escolha em fonte_id o identificador F1, F2 etc. da fonte que sustenta melhor aquela informação. '
        . 'Quando o cartão vier apenas do conteúdo-base, use fonte_id "BASE". '
        . 'Nunca invente identificadores ou URLs. ';
} else {

    $instrucoes .=
        'Use fonte_id "BASE" em todos os cartões. ';
}

if (
    $dificuldade ===
    'easy'
) {

    $instrucoes .=
        'NÍVEL BÁSICO: priorize conceitos fundamentais, definições, classificações e relações diretas. ';

} elseif (
    $dificuldade ===
    'medium'
) {

    $instrucoes .=
        'NÍVEL MÉDIO: misture fundamentos com comparação, conexão entre conceitos e pequenas aplicações. ';

} elseif (
    $dificuldade ===
    'hard'
) {

    $instrucoes .=
        'NÍVEL DIFÍCIL: priorize relações mais profundas, aplicação, distinções conceituais e explicações causais. ';

} else {

    $instrucoes .=
        'NÍVEL MISTO: distribua os cartões entre básicos, médios e difíceis, com progressão equilibrada. ';
}


$cardSchema = [
    'type' =>
        'object',

    'properties' => [
        'pergunta' => [
            'type' =>
                'string'
        ],

        'resposta' => [
            'type' =>
                'string'
        ],

        'fonte_id' => [
            'type' =>
                'string',

            'enum' =>
                $idsFontes
        ]
    ],

    'required' => [
        'pergunta',
        'resposta',
        'fonte_id'
    ],

    'additionalProperties' =>
        false
];

$schema = [
    'type' =>
        'object',

    'properties' => [
        'nome' => [
            'type' =>
                'string'
        ],

        'descricao' => [
            'type' =>
                'string'
        ],

        'cartoes' => [
            'type' =>
                'array',

            'minItems' =>
                $quantidade,

            'maxItems' =>
                $quantidade,

            'items' =>
                $cardSchema
        ]
    ],

    'required' => [
        'nome',
        'descricao',
        'cartoes'
    ],

    'additionalProperties' =>
        false
];


$entrada =
    "MATÉRIA: "
    . $materia
    . "\n"
    . "NÍVEL: "
    . $rotulosDificuldade[
        $dificuldade
    ]
    . "\n"
    . "QUANTIDADE: "
    . $quantidade
    . " cartões\n\n"
    . $materialBase;

if (
    $pesquisarWeb
) {

    $entrada .=
        "\n\nPESQUISA COMPLEMENTAR:\n"
        . $resumoPesquisa
        . "\n\nFONTES PESQUISADAS:\n"
        . implode(
            "\n",
            $listaFontes
        );
}


$payload = [
    'model' =>
        'gpt-6-luna',

    'store' =>
        false,

    'reasoning' => [
        'effort' =>
            'low'
    ],

    'instructions' =>
        $instrucoes,

    'input' =>
        $entrada,

    'max_output_tokens' =>
        min(
            9000,
            900
            +
            (
                $quantidade
                * 190
            )
        ),

    'text' => [
        'verbosity' =>
            'low',

        'format' => [
            'type' =>
                'json_schema',

            'name' =>
                'baralho_flashcards_foag',

            'strict' =>
                true,

            'schema' =>
                $schema
        ]
    ]
];


try {

    $response =
        foagChamarOpenAI(
            $apiKey,
            $payload,
            100
        );

    $output =
        foagOutputText(
            $response
        );

    $generated =
        json_decode(
            $output,
            true
        );

    if (
        !is_array(
            $generated
        )
    ) {

        throw new Exception(
            'A IA retornou o baralho em um formato inesperado.'
        );
    }

    $nome =
        mb_substr(
            trim(
                (string) (
                    $generated[
                        'nome'
                    ]
                    ?? ''
                )
            ),
            0,
            60
        );

    $descricao =
        mb_substr(
            trim(
                (string) (
                    $generated[
                        'descricao'
                    ]
                    ?? ''
                )
            ),
            0,
            180
        );

    $cartoes =
        [];

    $perguntasVistas =
        [];

    foreach (
        $generated[
            'cartoes'
        ]
        ?? []
        as $card
    ) {

        if (
            !is_array(
                $card
            )
        ) {

            continue;
        }

        $pergunta =
            mb_substr(
                trim(
                    (string) (
                        $card[
                            'pergunta'
                        ]
                        ?? ''
                    )
                ),
                0,
                500
            );

        $resposta =
            mb_substr(
                trim(
                    (string) (
                        $card[
                            'resposta'
                        ]
                        ?? ''
                    )
                ),
                0,
                1000
            );

        if (
            $pergunta === ''
            ||
            $resposta === ''
        ) {

            continue;
        }

        $assinatura =
            mb_strtolower(
                preg_replace(
                    '/\s+/u',
                    ' ',
                    $pergunta
                )
            );

        if (
            isset(
                $perguntasVistas[
                    $assinatura
                ]
            )
        ) {

            continue;
        }

        $perguntasVistas[
            $assinatura
        ] =
            true;

        $fonteId =
            trim(
                (string) (
                    $card[
                        'fonte_id'
                    ]
                    ?? 'BASE'
                )
            );

        if (
            !isset(
                $mapaFontes[
                    $fonteId
                ]
            )
        ) {

            $fonteId =
                'BASE';
        }

        $fonte =
            $mapaFontes[
                $fonteId
            ];

        $cartoes[] = [
            'pergunta' =>
                $pergunta,

            'resposta' =>
                $resposta,

            'fonte_titulo' =>
                $fonteId !== 'BASE'
                    ? (
                        $fonte[
                            'titulo'
                        ]
                        ?? ''
                    )
                    : '',

            'fonte_url' =>
                $fonteId !== 'BASE'
                    ? (
                        $fonte[
                            'url'
                        ]
                        ?? ''
                    )
                    : ''
        ];
    }

    if (
        count(
            $cartoes
        ) <
        $quantidade
    ) {

        throw new Exception(
            'A IA não conseguiu gerar todos os cartões com qualidade. Tente novamente.'
        );
    }

    foagResponder(
        200,
        [
            'sucesso' =>
                true,

            'baralho' => [
                'nome' =>
                    $nome !== ''
                        ? $nome
                        : 'Baralho com IA',

                'descricao' =>
                    $descricao,

                'cartoes' =>
                    array_slice(
                        $cartoes,
                        0,
                        $quantidade
                    )
            ],

            'fontes' =>
                $fontes,

            'meta' => [
                'modelo' =>
                    'gpt-6-luna',

                'pesquisa_web' =>
                    $pesquisarWeb,

                'quantidade' =>
                    $quantidade
            ]
        ]
    );

} catch (
    Exception $e
) {

    foagResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                $e->getMessage()
        ]
    );
}
