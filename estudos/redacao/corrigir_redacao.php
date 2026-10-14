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
// LOGIN / MÉTODO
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
// CHAVE OPENAI
// =========================================================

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
// ENTRADA
// =========================================================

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

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Dados inválidos.'
        ]
    );
}

$tema =
    trim(
        (string) (
            $dados[
                'tema'
            ]
            ?? ''
        )
    );

$titulo =
    trim(
        (string) (
            $dados[
                'titulo'
            ]
            ?? ''
        )
    );

$texto =
    trim(
        (string) (
            $dados[
                'texto'
            ]
            ?? ''
        )
    );

if (
    $tema === ''
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Informe o tema da redação.'
        ]
    );
}

if (
    $texto === ''
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'A redação está vazia.'
        ]
    );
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

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'A redação ultrapassa o limite permitido.'
        ]
    );
}

$quantidadePalavras =
    preg_match_all(
        '/\S+/u',
        $texto,
        $matches
    );

if (
    $quantidadePalavras < 80
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'A redação está muito curta para uma análise completa.'
        ]
    );
}


// =========================================================
// PROTEÇÃO CONTRA DUPLO CLIQUE
// =========================================================

$agora =
    microtime(
        true
    );

$ultimaCorrecao =
    (float) (
        $_SESSION[
            'foag_ultima_correcao_redacao'
        ]
        ?? 0
    );

if (
    $ultimaCorrecao > 0 &&
    (
        $agora -
        $ultimaCorrecao
    ) < 4
) {

    foagResponder(
        429,
        [
            'sucesso' => false,
            'mensagem' =>
                'Aguarde alguns segundos antes de solicitar outra correção.'
        ]
    );
}

$_SESSION[
    'foag_ultima_correcao_redacao'
] =
    $agora;


// =========================================================
// REFERÊNCIA DE CALIBRAÇÃO
// =========================================================
//
// Esta calibração foi construída a partir da Matriz de
// Referência oficial e das orientações pedagógicas das
// Cartilhas do Participante do Inep. A edição 2026 apresenta
// redações reais produzidas por participantes do Enem 2025
// acompanhadas de comentários pedagógicos.
//
// Os textos integrais das redações de referência NÃO são
// armazenados nem enviados pelo FOAG. O prompt usa somente
// características avaliativas e descritores resumidos.
//

$referenciaInep =
    'CALIBRAÇÃO OFICIAL E BENCHMARKS: '
    . 'Use como referência a Matriz de Redação do ENEM e o padrão pedagógico das Cartilhas do Participante do Inep, '
    . 'especialmente a edição 2026, que apresenta redações reais de participantes do ENEM 2025 com comentários pedagógicos. '
    . 'As redações de alta pontuação usadas pelo Inep como referência demonstram, em conjunto: '
    . '(1) domínio formal consistente, com desvios apenas excepcionais e não recorrentes para desempenho máximo em C1; '
    . '(2) abordagem completa do recorte temático e repertório sociocultural pertinente realmente incorporado ao raciocínio, e não apenas citado, para desempenho máximo em C2; '
    . '(3) projeto de texto estratégico, tese clara, argumentos selecionados e desenvolvidos de modo consistente, organizado e autoral para desempenho máximo em C3; '
    . '(4) articulação lógica entre frases e parágrafos e repertório diversificado de recursos coesivos usados com pertinência, sem conectivos artificiais, para desempenho máximo em C4; '
    . '(5) proposta de intervenção concreta, detalhada, relacionada ao problema e articulada à discussão para desempenho máximo em C5. '
    . 'COMPARE A QUALIDADE DO TEXTO ANALISADO COM ESSES BENCHMARKS. '
    . 'Não trate 200 como prêmio por cumprir um checklist: 200 significa desempenho comparável, naquela competência, ao padrão efetivamente reconhecido nas redações de alta pontuação comentadas pelo Inep. ';


// =========================================================
// DESCRITORES RESUMIDOS DAS FAIXAS
// =========================================================

$descritores =
    'FAIXAS DE PONTUAÇÃO — use exclusivamente 0, 40, 80, 120, 160 ou 200 em cada avaliação individual. '

    . 'C1: 200 = domínio formal excelente, desvios apenas excepcionais e não reincidentes; '
    . '160 = bom domínio, poucos desvios; '
    . '120 = domínio mediano, alguns desvios; '
    . '80 = domínio insuficiente, muitos desvios; '
    . '40 = domínio precário, desvios variados e frequentes; '
    . '0 = desconhecimento da modalidade formal. '

    . 'C2: 200 = tema plenamente desenvolvido com argumentação consistente, repertório produtivo e excelente domínio dissertativo-argumentativo; '
    . '160 = desenvolvimento consistente e bom domínio da estrutura; '
    . '120 = desenvolvimento previsível e domínio mediano; '
    . '80 = estrutura insuficiente, dependência forte da proposta/textos motivadores ou desenvolvimento frágil; '
    . '40 = tangenciamento do tema ou estrutura precária; '
    . '0 = fuga ao tema ou não atendimento ao tipo dissertativo-argumentativo. '

    . 'C3: 200 = informações, fatos e opiniões consistentes, organizados e autorais em defesa do ponto de vista; '
    . '160 = organização clara com indícios de autoria; '
    . '120 = organização limitada ou pouco desenvolvida; '
    . '80 = desorganização, contradições ou forte limitação argumentativa; '
    . '40 = ideias pouco relacionadas/incoerentes e sem defesa efetiva de ponto de vista; '
    . '0 = informações não relacionadas e ausência de defesa de ponto de vista. '

    . 'C4: 200 = articulação muito boa e repertório diversificado de recursos coesivos; '
    . '160 = boa articulação, poucas inadequações e diversidade coesiva; '
    . '120 = articulação mediana, com inadequações e pouca diversidade; '
    . '80 = articulação insuficiente, muitas inadequações e repertório limitado; '
    . '40 = articulação precária; '
    . '0 = ausência de articulação. '

    . 'C5: 200 = proposta de intervenção muito bem elaborada, detalhada, relacionada ao tema e articulada ao texto; '
    . '160 = proposta bem elaborada e articulada; '
    . '120 = proposta mediana; '
    . '80 = proposta insuficiente ou pouco articulada; '
    . '40 = proposta vaga, precária ou apenas ligada ao assunto; '
    . '0 = ausência de proposta, proposta desconectada ou incompatível com o critério. ';


// =========================================================
// INSTRUÇÕES COMUNS
// =========================================================

$instrucoesBase =
    'Você atua como avaliador educacional de redação no padrão ENEM. '
    . 'Sua função é CORRIGIR, não motivar nem agradar. '
    . 'A nota deve refletir somente o desempenho demonstrado no texto. '
    . 'Se a qualidade estiver entre duas faixas, escolha a MENOR, salvo quando houver evidências claras, reiteradas e suficientes para a faixa superior. '
    . 'Não transforme intenção do autor em mérito que não foi executado no texto. '
    . 'Não premie tamanho, vocabulário rebuscado, citações famosas, quantidade de conectivos ou conclusão extensa por si só. '
    . 'Repertório decorativo, coringa, forçado, impreciso ou sem função argumentativa não sustenta C2 alta. '
    . 'Argumentos apenas citados, enumerados ou repetidos sem explicação não sustentam C3 alta. '
    . 'Conectivos usados mecanicamente ou em excesso não sustentam C4 alta. '
    . 'Uma proposta genérica, mesmo contendo palavras que parecem agente/ação/meio, não sustenta C5 alta se não estiver concreta e articulada ao problema desenvolvido. '
    . 'Em C1, diferencie erro isolado de padrão recorrente; 200 só é cabível quando desvios são realmente excepcionais. '
    . 'Analise possível tangenciamento e fuga ao tema com severidade. '
    . 'Se houver fuga completa ao tema ou se o texto não for predominantemente dissertativo-argumentativo, marque a situação correspondente. '
    . 'Não use nota zero total apenas porque o texto é fraco: zero por situação exige uma condição grave real. '
    . 'Não invente erro gramatical, repertório, citação ou problema que não esteja no texto. '
    . 'Nos comentários de trechos, só cite sequências que existam literalmente na redação. '
    . 'Para cada competência, diga objetivamente por que recebeu aquela faixa e o que falta para alcançar a próxima. '
    . 'Pontos fortes só devem aparecer quando forem demonstráveis. '
    . 'Priorize falhas que alteram efetivamente a pontuação. '
    . 'Esta é uma estimativa educacional e nunca deve ser apresentada como correção oficial do Inep. '
    . $referenciaInep
    . $descritores;


// =========================================================
// TEXTO ENVIADO A CADA AVALIADOR
// =========================================================

$entrada =
    "TEMA PROPOSTO:\n"
    . $tema
    . "\n\n";

if (
    $titulo !== ''
) {

    $entrada .=
        "TÍTULO DO ESTUDANTE:\n"
        . $titulo
        . "\n\n";
}

$entrada .=
    "REDAÇÃO DO ESTUDANTE:\n"
    . $texto;


// =========================================================
// SCHEMA
// =========================================================

$notaEnum = [
    0,
    40,
    80,
    120,
    160,
    200
];

$competenciaSchema = [
    'type' =>
        'object',

    'properties' => [
        'nota' => [
            'type' =>
                'integer',

            'enum' =>
                $notaEnum
        ],

        'feedback' => [
            'type' =>
                'string'
        ],

        'para_subir' => [
            'type' =>
                'string'
        ]
    ],

    'required' => [
        'nota',
        'feedback',
        'para_subir'
    ],

    'additionalProperties' =>
        false
];

$schema = [
    'type' =>
        'object',

    'properties' => [
        'situacao' => [
            'type' =>
                'string',

            'enum' => [
                'normal',
                'fuga_ao_tema',
                'nao_dissertativo'
            ]
        ],

        'motivo_situacao' => [
            'type' =>
                'string'
        ],

        'resumo' => [
            'type' =>
                'string'
        ],

        'competencias' => [
            'type' =>
                'object',

            'properties' => [
                'c1' =>
                    $competenciaSchema,

                'c2' =>
                    $competenciaSchema,

                'c3' =>
                    $competenciaSchema,

                'c4' =>
                    $competenciaSchema,

                'c5' =>
                    $competenciaSchema
            ],

            'required' => [
                'c1',
                'c2',
                'c3',
                'c4',
                'c5'
            ],

            'additionalProperties' =>
                false
        ],

        'pontos_fortes' => [
            'type' =>
                'array',

            'items' => [
                'type' =>
                    'string'
            ]
        ],

        'melhorias' => [
            'type' =>
                'array',

            'items' => [
                'type' =>
                    'string'
            ]
        ],

        'observacoes' => [
            'type' =>
                'array',

            'items' => [
                'type' =>
                    'object',

                'properties' => [
                    'trecho' => [
                        'type' =>
                            'string'
                    ],

                    'comentario' => [
                        'type' =>
                            'string'
                    ]
                ],

                'required' => [
                    'trecho',
                    'comentario'
                ],

                'additionalProperties' =>
                    false
            ]
        ]
    ],

    'required' => [
        'situacao',
        'motivo_situacao',
        'resumo',
        'competencias',
        'pontos_fortes',
        'melhorias',
        'observacoes'
    ],

    'additionalProperties' =>
        false
];


// =========================================================
// FUNÇÕES DE API
// =========================================================

function foagExtrairOutputText(
    array $resposta
): string {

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

            $tipo =
                $conteudo[
                    'type'
                ]
                ?? '';

            if (
                $tipo ===
                'refusal'
            ) {

                throw new Exception(
                    'A IA não conseguiu analisar esta redação.'
                );
            }

            if (
                $tipo ===
                'output_text'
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

    return trim(
        $texto
    );
}


function foagChamarAvaliador(
    string $apiKey,
    string $instrucoes,
    string $entrada,
    array $schema,
    string $identificador
): array {

    $payload = [
        'model' =>
            'gpt-6-luna',

        'store' =>
            false,

        'reasoning' => [
            'effort' =>
                'medium'
        ],

        'instructions' =>
            $instrucoes,

        'input' =>
            $entrada,

        'max_output_tokens' =>
            2600,

        'text' => [
            'format' => [
                'type' =>
                    'json_schema',

                'name' =>
                    'correcao_enem_'
                    . $identificador,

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

        throw new Exception(
            'Não foi possível preparar a redação para análise.'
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
                90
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

        throw new Exception(
            'Falha de conexão com a OpenAI. '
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

        if (
            $mensagem === ''
        ) {

            $mensagem =
                'Não foi possível concluir a correção.'
                ;
        }

        throw new Exception(
            $mensagem
        );
    }

    $output =
        foagExtrairOutputText(
            $resposta
        );

    if (
        $output === ''
    ) {

        throw new Exception(
            'A IA não retornou a avaliação.'
        );
    }

    $avaliacao =
        json_decode(
            $output,
            true
        );

    if (
        !is_array(
            $avaliacao
        )
    ) {

        throw new Exception(
            'A IA retornou a avaliação em formato inesperado.'
        );
    }

    return $avaliacao;
}


// =========================================================
// NORMALIZAÇÃO
// =========================================================

function foagNormalizarAvaliacao(
    array $avaliacao,
    array $notaEnum
): array {

    $situacao =
        (string) (
            $avaliacao[
                'situacao'
            ]
            ?? 'normal'
        );

    if (
        !in_array(
            $situacao,
            [
                'normal',
                'fuga_ao_tema',
                'nao_dissertativo'
            ],
            true
        )
    ) {

        $situacao =
            'normal';
    }

    $competenciasOriginais =
        is_array(
            $avaliacao[
                'competencias'
            ]
            ?? null
        )
            ? $avaliacao[
                'competencias'
            ]
            : [];

    $competencias =
        [];

    $total =
        0;

    foreach (
        [
            'c1',
            'c2',
            'c3',
            'c4',
            'c5'
        ]
        as $chave
    ) {

        $item =
            is_array(
                $competenciasOriginais[
                    $chave
                ]
                ?? null
            )
                ? $competenciasOriginais[
                    $chave
                ]
                : [];

        $nota =
            (int) (
                $item[
                    'nota'
                ]
                ?? 0
            );

        if (
            !in_array(
                $nota,
                $notaEnum,
                true
            )
        ) {

            $nota =
                0;
        }

        if (
            $situacao !==
            'normal'
        ) {

            $nota =
                0;
        }

        $competencias[
            $chave
        ] = [
            'nota' =>
                $nota,

            'feedback' =>
                trim(
                    (string) (
                        $item[
                            'feedback'
                        ]
                        ?? ''
                    )
                ),

            'para_subir' =>
                trim(
                    (string) (
                        $item[
                            'para_subir'
                        ]
                        ?? ''
                    )
                )
        ];

        $total +=
            $nota;
    }

    return [
        'situacao' =>
            $situacao,

        'motivo_situacao' =>
            trim(
                (string) (
                    $avaliacao[
                        'motivo_situacao'
                    ]
                    ?? ''
                )
            ),

        'resumo' =>
            trim(
                (string) (
                    $avaliacao[
                        'resumo'
                    ]
                    ?? ''
                )
            ),

        'competencias' =>
            $competencias,

        'pontos_fortes' =>
            is_array(
                $avaliacao[
                    'pontos_fortes'
                ]
                ?? null
            )
                ? $avaliacao[
                    'pontos_fortes'
                ]
                : [],

        'melhorias' =>
            is_array(
                $avaliacao[
                    'melhorias'
                ]
                ?? null
            )
                ? $avaliacao[
                    'melhorias'
                ]
                : [],

        'observacoes' =>
            is_array(
                $avaliacao[
                    'observacoes'
                ]
                ?? null
            )
                ? $avaliacao[
                    'observacoes'
                ]
                : [],

        'total' =>
            $total
    ];
}


function foagTemDiscrepancia(
    array $a,
    array $b
): bool {

    if (
        $a[
            'situacao'
        ] !==
        $b[
            'situacao'
        ]
    ) {

        return true;
    }

    if (
        abs(
            $a[
                'total'
            ] -
            $b[
                'total'
            ]
        ) > 100
    ) {

        return true;
    }

    foreach (
        [
            'c1',
            'c2',
            'c3',
            'c4',
            'c5'
        ]
        as $chave
    ) {

        if (
            abs(
                $a[
                    'competencias'
                ][
                    $chave
                ][
                    'nota'
                ] -
                $b[
                    'competencias'
                ][
                    $chave
                ][
                    'nota'
                ]
            ) > 80
        ) {

            return true;
        }
    }

    return false;
}


function foagDistancia(
    array $a,
    array $b
): int {

    $distancia =
        abs(
            $a[
                'total'
            ] -
            $b[
                'total'
            ]
        );

    foreach (
        [
            'c1',
            'c2',
            'c3',
            'c4',
            'c5'
        ]
        as $chave
    ) {

        $distancia +=
            abs(
                $a[
                    'competencias'
                ][
                    $chave
                ][
                    'nota'
                ] -
                $b[
                    'competencias'
                ][
                    $chave
                ][
                    'nota'
                ]
            );
    }

    return $distancia;
}


function foagLimitarListaTextos(
    $lista,
    int $maximo
): array {

    if (
        !is_array(
            $lista
        )
    ) {

        return [];
    }

    $saida =
        [];

    foreach (
        $lista
        as $item
    ) {

        $valor =
            trim(
                (string) $item
            );

        if (
            $valor === ''
        ) {

            continue;
        }

        $chave =
            mb_strtolower(
                $valor
            );

        $duplicado =
            false;

        foreach (
            $saida
            as $existente
        ) {

            if (
                mb_strtolower(
                    $existente
                ) === $chave
            ) {

                $duplicado =
                    true;

                break;
            }
        }

        if (
            $duplicado
        ) {

            continue;
        }

        $saida[] =
            mb_substr(
                $valor,
                0,
                800
            );

        if (
            count(
                $saida
            ) >= $maximo
        ) {

            break;
        }
    }

    return $saida;
}


// =========================================================
// DUPLA CORREÇÃO INDEPENDENTE
// =========================================================

try {

    $avaliador1 =
        foagNormalizarAvaliacao(
            foagChamarAvaliador(
                $apiKey,
                $instrucoesBase
                    . ' Você é o AVALIADOR 1. Faça uma correção independente e conservadora. '
                    . 'Não suponha qual nota outro avaliador daria. Analise do zero.',
                $entrada,
                $schema,
                'avaliador_1'
            ),
            $notaEnum
        );

    $avaliador2 =
        foagNormalizarAvaliacao(
            foagChamarAvaliador(
                $apiKey,
                $instrucoesBase
                    . ' Você é o AVALIADOR 2. Sua correção deve ser completamente independente. '
                    . 'Faça sua própria leitura do texto e aplique as faixas sem tentar equilibrar ou adivinhar outra correção.',
                $entrada,
                $schema,
                'avaliador_2'
            ),
            $notaEnum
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


$discrepanciaInicial =
    foagTemDiscrepancia(
        $avaliador1,
        $avaliador2
    );

$terceiroUsado =
    false;

$avaliador3 =
    null;

$selecionados = [
    $avaliador1,
    $avaliador2
];

$metodo =
    'Média de dois avaliadores independentes simulados.';


// =========================================================
// TERCEIRO AVALIADOR QUANDO HÁ DISCREPÂNCIA
// =========================================================

if (
    $discrepanciaInicial
) {

    $terceiroUsado =
        true;

    try {

        $avaliador3 =
            foagNormalizarAvaliacao(
                foagChamarAvaliador(
                    $apiKey,
                    $instrucoesBase
                        . ' Você é o AVALIADOR 3, chamado por haver discrepância entre duas correções anteriores. '
                        . 'Você NÃO receberá as notas anteriores para não sofrer ancoragem. '
                        . 'Faça uma terceira correção independente, especialmente rigorosa na distinção entre 120, 160 e 200.',
                    $entrada,
                    $schema,
                    'avaliador_3'
                ),
                $notaEnum
            );

    } catch (
        Exception $e
    ) {

        foagResponder(
            502,
            [
                'sucesso' => false,
                'mensagem' =>
                    'Houve discrepância entre as duas correções e o terceiro avaliador não pôde concluir: '
                    . $e->getMessage()
            ]
        );
    }

    $pares = [
        [
            $avaliador1,
            $avaliador3
        ],
        [
            $avaliador2,
            $avaliador3
        ],
        [
            $avaliador1,
            $avaliador2
        ]
    ];

    $paresValidos =
        [];

    foreach (
        $pares
        as $par
    ) {

        if (
            !foagTemDiscrepancia(
                $par[0],
                $par[1]
            )
        ) {

            $paresValidos[] = [
                'par' =>
                    $par,

                'distancia' =>
                    foagDistancia(
                        $par[0],
                        $par[1]
                    )
            ];
        }
    }

    if (
        count(
            $paresValidos
        ) > 0
    ) {

        usort(
            $paresValidos,
            function (
                $x,
                $y
            ) {

                return $x[
                    'distancia'
                ] <=>
                $y[
                    'distancia'
                ];
            }
        );

        $selecionados =
            $paresValidos[0][
                'par'
            ];

        $metodo =
            'Houve discrepância inicial; foi usado um terceiro avaliador e consideradas as duas avaliações compatíveis mais próximas.';

    } else {

        $tres = [
            $avaliador1,
            $avaliador2,
            $avaliador3
        ];

        usort(
            $tres,
            function (
                $x,
                $y
            ) {

                return $x[
                    'total'
                ] <=>
                $y[
                    'total'
                ];
            }
        );

        /*
         * Em uma situação real do ENEM, casos persistentes
         * podem seguir para banca. Como o FOAG é uma
         * ferramenta educacional, usa o avaliador mediano
         * como arbitragem conservadora.
         */

        $selecionados = [
            $tres[1],
            $tres[1]
        ];

        $metodo =
            'A discrepância persistiu após o terceiro avaliador; o FOAG usou a avaliação mediana como arbitragem educacional.';
    }
}


// =========================================================
// RESULTADO FINAL
// =========================================================

$a =
    $selecionados[0];

$b =
    $selecionados[1];

$nomes = [
    'c1' =>
        'Norma-padrão',

    'c2' =>
        'Compreensão do tema',

    'c3' =>
        'Argumentação',

    'c4' =>
        'Coesão',

    'c5' =>
        'Proposta de intervenção'
];

$competenciasFinais =
    [];

$notaTotal =
    0;

foreach (
    $nomes
    as $chave =>
    $nome
) {

    $notaA =
        (int) $a[
            'competencias'
        ][
            $chave
        ][
            'nota'
        ];

    $notaB =
        (int) $b[
            'competencias'
        ][
            $chave
        ][
            'nota'
        ];

    $notaFinal =
        (int) round(
            (
                $notaA +
                $notaB
            ) / 2
        );

    $notaTotal +=
        $notaFinal;

    $maisRigoroso =
        $notaA <= $notaB
            ? $a
            : $b;

    $feedback =
        trim(
            (string) $maisRigoroso[
                'competencias'
            ][
                $chave
            ][
                'feedback'
            ]
        );

    $paraSubir =
        trim(
            (string) $maisRigoroso[
                'competencias'
            ][
                $chave
            ][
                'para_subir'
            ]
        );

    if (
        $paraSubir !== ''
    ) {

        $feedback .=
            (
                $feedback !== ''
                    ? ' '
                    : ''
            )
            . 'Para subir de faixa: '
            . $paraSubir;
    }

    $competenciasFinais[] = [
        'nome' =>
            $nome,

        'nota' =>
            $notaFinal,

        'feedback' =>
            $feedback
    ];
}


// =========================================================
// SITUAÇÃO ZERO
// =========================================================

$situacaoFinal =
    'normal';

$motivoSituacao =
    '';

if (
    $a[
        'situacao'
    ] !== 'normal'
    &&
    $b[
        'situacao'
    ] !== 'normal'
) {

    $situacaoFinal =
        $a[
            'situacao'
        ];

    $motivoSituacao =
        trim(
            $a[
                'motivo_situacao'
            ]
            ?: $b[
                'motivo_situacao'
            ]
        );

    $notaTotal =
        0;

    foreach (
        $competenciasFinais
        as &$competencia
    ) {

        $competencia[
            'nota'
        ] =
            0;
    }

    unset(
        $competencia
    );
}


// =========================================================
// RESUMO E FEEDBACK
// =========================================================

$avaliadorMaisRigoroso =
    $a[
        'total'
    ] <=
    $b[
        'total'
    ]
        ? $a
        : $b;

if (
    $situacaoFinal !==
    'normal'
) {

    $tituloResultado =
        'Redação zerada na simulação';

    $resumo =
        $motivoSituacao !== ''
            ? $motivoSituacao
            : 'A redação apresentou uma condição grave incompatível com os critérios da proposta.';

} else {

    if (
        $notaTotal >= 960
    ) {

        $tituloResultado =
            'Desempenho excepcional';

    } elseif (
        $notaTotal >= 880
    ) {

        $tituloResultado =
            'Desempenho muito alto';

    } elseif (
        $notaTotal >= 760
    ) {

        $tituloResultado =
            'Bom desempenho';

    } elseif (
        $notaTotal >= 600
    ) {

        $tituloResultado =
            'Desempenho intermediário';

    } else {

        $tituloResultado =
            'Há pontos importantes a corrigir';
    }

    $resumo =
        trim(
            (string) $avaliadorMaisRigoroso[
                'resumo'
            ]
        );
}

$pontosFortes =
    foagLimitarListaTextos(
        $avaliadorMaisRigoroso[
            'pontos_fortes'
        ],
        4
    );

$melhoriasMescladas =
    array_merge(
        $a[
            'melhorias'
        ],
        $b[
            'melhorias'
        ]
    );

$melhorias =
    foagLimitarListaTextos(
        $melhoriasMescladas,
        5
    );


// =========================================================
// OBSERVAÇÕES EM TRECHOS REAIS
// =========================================================

$observacoes =
    [];

$fontesObservacoes = [
    $a[
        'observacoes'
    ],
    $b[
        'observacoes'
    ]
];

foreach (
    $fontesObservacoes
    as $lista
) {

    if (
        !is_array(
            $lista
        )
    ) {

        continue;
    }

    foreach (
        $lista
        as $observacao
    ) {

        if (
            !is_array(
                $observacao
            )
        ) {

            continue;
        }

        $trecho =
            trim(
                (string) (
                    $observacao[
                        'trecho'
                    ]
                    ?? ''
                )
            );

        $comentario =
            trim(
                (string) (
                    $observacao[
                        'comentario'
                    ]
                    ?? ''
                )
            );

        if (
            $trecho === ''
            ||
            $comentario === ''
        ) {

            continue;
        }

        if (
            mb_stripos(
                $texto,
                $trecho
            ) === false
        ) {

            continue;
        }

        $jaExiste =
            false;

        foreach (
            $observacoes
            as $existente
        ) {

            if (
                mb_strtolower(
                    $existente[
                        'trecho'
                    ]
                ) ===
                mb_strtolower(
                    $trecho
                )
            ) {

                $jaExiste =
                    true;

                break;
            }
        }

        if (
            $jaExiste
        ) {

            continue;
        }

        $observacoes[] = [
            'trecho' =>
                mb_substr(
                    $trecho,
                    0,
                    350
                ),

            'comentario' =>
                mb_substr(
                    $comentario,
                    0,
                    850
                )
        ];

        if (
            count(
                $observacoes
            ) >= 6
        ) {

            break 2;
        }
    }
}


// =========================================================
// CALIBRAÇÃO EXPOSTA À INTERFACE
// =========================================================

$calibracao = [
    'avaliador_1' =>
        $avaliador1[
            'total'
        ],

    'avaliador_2' =>
        $avaliador2[
            'total'
        ],

    'avaliador_3' =>
        $avaliador3 !== null
            ? $avaliador3[
                'total'
            ]
            : null,

    'terceiro_usado' =>
        $terceiroUsado,

    'discrepancia_inicial' =>
        $discrepanciaInicial,

    'metodo' =>
        $metodo,

    'referencia' =>
        'Matriz oficial do ENEM + Cartilha do Participante do Inep 2026, com calibração baseada nos padrões pedagógicos observados em redações reais do ENEM 2025.'
];


// =========================================================
// SAÍDA
// =========================================================

// HISTORICO MYSQL: copia imutavel de texto + avaliacao.
// Mesmo se o banco estiver indisponivel, devolvemos o resultado ja calculado
// pela IA para nao obrigar o estudante a pagar por uma nova correcao.
$correcaoFinal = [
    'nota_total' => $notaTotal,
    'titulo_resultado' => $tituloResultado,
    'resumo' => $resumo,
    'competencias' => $competenciasFinais,
    'pontos_fortes' => $pontosFortes,
    'melhorias' => $melhorias,
    'observacoes' => $observacoes,
    'situacao' => $situacaoFinal,
    'calibracao' => $calibracao
];
$historicoSalvo = false;
try {
    require_once __DIR__ . '/../../includes/foag_redacao_mysql.php';
    foag_red_salvar_correcao((string)$_SESSION['codigo_usuario'],[
        'id'=>(string)($dados['id']??''),
        'tema'=>$tema,
        'titulo'=>$titulo,
        'texto'=>$texto
    ],$correcaoFinal);
    $historicoSalvo=true;
} catch (Throwable $e) {
    error_log('FOAG Redacao: historico da correcao nao foi salvo: '.$e->getMessage());
}
foagResponder(200,[
    'sucesso'=>true,
    'correcao'=>$correcaoFinal,
    'historico_salvo'=>$historicoSalvo,
    'aviso'=>$historicoSalvo?null:'Correção concluída, mas não foi possível salvar no histórico do banco.'
]);
