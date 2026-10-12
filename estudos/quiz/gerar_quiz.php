<?php

session_start();

header(
    'Content-Type: application/json; charset=utf-8'
);


// =========================================================
// RESPOSTA JSON
// =========================================================

function foagQuizResponder(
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
// AUTENTICAÇÃO / MÉTODO
// =========================================================

if (
    empty(
        $_SESSION[
            'codigo_usuario'
        ]
    )
) {

    foagQuizResponder(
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

    foagQuizResponder(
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

    foagQuizResponder(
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

    foagQuizResponder(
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

    foagQuizResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Dados inválidos.'
        ]
    );
}

$quantidade =
    (int) (
        $dados[
            'quantidade'
        ]
        ?? 10
    );

$dificuldade =
    trim(
        (string) (
            $dados[
                'dificuldade'
            ]
            ?? 'medium'
        )
    );

$tipo =
    trim(
        (string) (
            $dados[
                'tipo'
            ]
            ?? 'multiple'
        )
    );

$materiaSelecionada =
    trim(
        (string) (
            $dados[
                'materia_selecionada'
            ]
            ?? 'geral'
        )
    );

$conteudosRecebidos =
    $dados[
        'conteudos'
    ]
    ?? [];

if (
    !in_array(
        $quantidade,
        [
            5,
            10,
            15,
            20
        ],
        true
    )
) {

    foagQuizResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Quantidade de questões inválida.'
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
            'adaptive'
        ],
        true
    )
) {

    foagQuizResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Dificuldade inválida.'
        ]
    );
}

if (
    !in_array(
        $tipo,
        [
            'multiple',
            'truefalse',
            'mixed'
        ],
        true
    )
) {

    foagQuizResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Tipo de questão inválido.'
        ]
    );
}

if (
    !is_array(
        $conteudosRecebidos
    )
    ||
    count(
        $conteudosRecebidos
    ) === 0
) {

    foagQuizResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Selecione pelo menos uma anotação ou um baralho.'
        ]
    );
}


// =========================================================
// PROTEÇÃO CONTRA CLIQUES REPETIDOS
// =========================================================

$agora =
    microtime(
        true
    );

$ultimaGeracao =
    (float) (
        $_SESSION[
            'foag_ultima_geracao_quiz'
        ]
        ?? 0
    );

if (
    $ultimaGeracao > 0 &&
    (
        $agora -
        $ultimaGeracao
    ) < 3
) {

    foagQuizResponder(
        429,
        [
            'sucesso' => false,
            'mensagem' =>
                'Aguarde alguns segundos antes de gerar outro quiz.'
        ]
    );
}

$_SESSION[
    'foag_ultima_geracao_quiz'
] =
    $agora;


// =========================================================
// SANITIZAÇÃO DOS CONTEÚDOS
// =========================================================

$conteudos =
    [];

$totalCaracteres =
    0;

$limiteItens =
    180;

$limiteCaracteres =
    90000;

foreach (
    $conteudosRecebidos
    as $indice =>
    $item
) {

    if (
        !is_array(
            $item
        )
    ) {

        continue;
    }

    if (
        count(
            $conteudos
        ) >=
        $limiteItens
    ) {

        break;
    }

    $tipoConteudo =
        trim(
            (string) (
                $item[
                    'tipo'
                ]
                ?? ''
            )
        );

    if (
        $tipoConteudo ===
        'anotacao'
    ) {

        $titulo =
            trim(
                (string) (
                    $item[
                        'titulo'
                    ]
                    ?? 'Anotação'
                )
            );

        $texto =
            trim(
                (string) (
                    $item[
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

        $titulo =
            mb_substr(
                $titulo,
                0,
                180
            );

        $texto =
            mb_substr(
                $texto,
                0,
                8000
            );

        $registro = [
            'id_fonte' =>
                'anotacao_'
                . (
                    count(
                        $conteudos
                    ) + 1
                ),

            'tipo' =>
                'anotacao',

            'titulo' =>
                $titulo,

            'materia' =>
                mb_substr(
                    trim(
                        (string) (
                            $item[
                                'materia'
                            ]
                            ?? 'Geral'
                        )
                    ),
                    0,
                    100
                ),

            'texto' =>
                $texto
        ];

    } elseif (
        $tipoConteudo ===
        'flashcard'
    ) {

        $pergunta =
            trim(
                (string) (
                    $item[
                        'pergunta'
                    ]
                    ?? ''
                )
            );

        $resposta =
            trim(
                (string) (
                    $item[
                        'resposta'
                    ]
                    ?? ''
                )
            );

        if (
            $pergunta === ''
            ||
            $resposta === ''
        ) {

            continue;
        }

        $registro = [
            'id_fonte' =>
                'flashcard_'
                . (
                    count(
                        $conteudos
                    ) + 1
                ),

            'tipo' =>
                'flashcard',

            'baralho' =>
                mb_substr(
                    trim(
                        (string) (
                            $item[
                                'baralho'
                            ]
                            ?? 'Baralho'
                        )
                    ),
                    0,
                    160
                ),

            'materia' =>
                mb_substr(
                    trim(
                        (string) (
                            $item[
                                'materia'
                            ]
                            ?? ''
                        )
                    ),
                    0,
                    100
                ),

            'pergunta' =>
                mb_substr(
                    $pergunta,
                    0,
                    1200
                ),

            'resposta' =>
                mb_substr(
                    $resposta,
                    0,
                    2500
                )
        ];

    } else {

        continue;
    }

    $tamanho =
        mb_strlen(
            json_encode(
                $registro,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            ) ?: ''
        );

    if (
        (
            $totalCaracteres +
            $tamanho
        ) >
        $limiteCaracteres
    ) {

        break;
    }

    $totalCaracteres +=
        $tamanho;

    $conteudos[] =
        $registro;
}

if (
    count(
        $conteudos
    ) === 0
) {

    foagQuizResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Os conteúdos selecionados estão vazios.'
        ]
    );
}


// =========================================================
// PESQUISA COMPLEMENTAR NA WEB
// =========================================================
//
// Fluxo:
// 1. usa o material selecionado para identificar o assunto;
// 2. pesquisa informações complementares na web;
// 3. guarda um resumo da pesquisa e as fontes consultadas;
// 4. o gerador do quiz usa material + pesquisa.
//

$materialPesquisa =
    json_encode(
        $conteudos,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

$pesquisaPayload = [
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
                'web_search',

            'search_context_size' =>
                'low',

            'external_web_access' =>
                true,

            'filters' => [
                'blocked_domains' => [
                    'reddit.com',
                    'quora.com',
                    'tiktok.com',
                    'facebook.com',
                    'instagram.com',
                    'x.com'
                ]
            ]
        ]
    ],

    'tool_choice' =>
        'required',

    'include' => [
        'web_search_call.action.sources'
    ],

    'instructions' =>
        'Você é o pesquisador educacional do FOAG. '
        . 'Analise o material de estudo enviado, identifique os tópicos centrais e faça uma busca na web para complementar o estudo. '
        . 'Pesquise somente conteúdos diretamente relacionados ao que o estudante está estudando. '
        . 'Priorize fontes institucionais, governamentais, universidades, museus, organizações científicas, livros/enciclopédias confiáveis e materiais educacionais reconhecidos. '
        . 'Evite fóruns, redes sociais, páginas de opinião e conteúdo sensacionalista. '
        . 'Não abandone o recorte do material original. '
        . 'Procure definições, relações importantes, contexto, exemplos, aplicações, causas/consequências e informações úteis que ampliem o tema sem avançar para assuntos desconectados. '
        . 'Produza um resumo factual e compacto para ser usado por outro modelo na criação de um quiz. '
        . 'Não crie perguntas ainda. '
        . 'Quando houver divergência entre uma anotação do aluno e uma fonte confiável, sinalize isso claramente no resumo para que o quiz não reforce informação incorreta.',

    'input' =>
        "MATÉRIA/FILTRO: "
        . (
            $materiaSelecionada !== ''
                ? $materiaSelecionada
                : 'geral'
        )
        . "\n\n"
        . "MATERIAL DE ESTUDO SELECIONADO:\n"
        . $materialPesquisa,

    'max_output_tokens' =>
        1500
];

$pesquisaJson =
    json_encode(
        $pesquisaPayload,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

if (
    $pesquisaJson === false
) {

    foagQuizResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível preparar a pesquisa complementar.'
        ]
    );
}

$chPesquisa =
    curl_init(
        'https://api.openai.com/v1/responses'
    );

curl_setopt_array(
    $chPesquisa,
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
            $pesquisaJson,

        CURLOPT_CONNECTTIMEOUT =>
            10,

        CURLOPT_TIMEOUT =>
            70
    ]
);

$pesquisaBruta =
    curl_exec(
        $chPesquisa
    );

if (
    $pesquisaBruta === false
) {

    $erroPesquisa =
        curl_error(
            $chPesquisa
        );

    curl_close(
        $chPesquisa
    );

    foagQuizResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível pesquisar informações complementares para o quiz. '
                . (
                    $erroPesquisa !== ''
                        ? $erroPesquisa
                        : 'Tente novamente.'
                )
        ]
    );
}

$statusPesquisa =
    (int) curl_getinfo(
        $chPesquisa,
        CURLINFO_HTTP_CODE
    );

curl_close(
    $chPesquisa
);

$pesquisaResposta =
    json_decode(
        $pesquisaBruta,
        true
    );

if (
    !is_array(
        $pesquisaResposta
    )
) {

    foagQuizResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A pesquisa complementar retornou uma resposta inválida.'
        ]
    );
}

if (
    $statusPesquisa < 200 ||
    $statusPesquisa >= 300
) {

    $mensagemPesquisa =
        trim(
            (string) (
                $pesquisaResposta[
                    'error'
                ][
                    'message'
                ]
                ?? ''
            )
        );

    if (
        $statusPesquisa === 429
    ) {

        $mensagemPesquisa =
            'O limite da API foi atingido durante a pesquisa complementar ou os créditos disponíveis acabaram.';

    } elseif (
        $statusPesquisa >= 500
    ) {

        $mensagemPesquisa =
            'A pesquisa complementar da OpenAI está temporariamente indisponível.';
    }

    foagQuizResponder(
        (
            $statusPesquisa >= 400 &&
            $statusPesquisa <= 599
        )
            ? $statusPesquisa
            : 502,

        [
            'sucesso' => false,
            'mensagem' =>
                $mensagemPesquisa !== ''
                    ? $mensagemPesquisa
                    : 'Não foi possível pesquisar informações complementares para o quiz.'
        ]
    );
}


// =========================================================
// EXTRAIR RESUMO + FONTES DA PESQUISA
// =========================================================

$pesquisaTexto =
    '';

$fontesPesquisa =
    [];

$urlsVistas =
    [];


function foagAdicionarFontePesquisa(
    array &$fontes,
    array &$urlsVistas,
    string $url,
    string $titulo = ''
): void {

    $url =
        trim(
            $url
        );

    $titulo =
        trim(
            $titulo
        );

    if (
        $url === ''
        ||
        !preg_match(
            '#^https?://#i',
            $url
        )
    ) {

        return;
    }

    if (
        isset(
            $urlsVistas[
                $url
            ]
        )
    ) {

        return;
    }

    if (
        count(
            $fontes
        ) >= 10
    ) {

        return;
    }

    $urlsVistas[
        $url
    ] =
        true;

    $fontes[] = [
        'url' =>
            $url,

        'titulo' =>
            $titulo !== ''
                ? mb_substr(
                    $titulo,
                    0,
                    220
                )
                : parse_url(
                    $url,
                    PHP_URL_HOST
                )
    ];
}


foreach (
    $pesquisaResposta[
        'output'
    ]
    ?? []
    as $itemPesquisa
) {

    $tipoItem =
        $itemPesquisa[
            'type'
        ]
        ?? '';

    if (
        $tipoItem ===
        'web_search_call'
    ) {

        $sources =
            $itemPesquisa[
                'action'
            ][
                'sources'
            ]
            ?? [];

        if (
            is_array(
                $sources
            )
        ) {

            foreach (
                $sources
                as $source
            ) {

                if (
                    !is_array(
                        $source
                    )
                ) {

                    continue;
                }

                foagAdicionarFontePesquisa(
                    $fontesPesquisa,
                    $urlsVistas,
                    (string) (
                        $source[
                            'url'
                        ]
                        ?? ''
                    ),
                    (string) (
                        $source[
                            'title'
                        ]
                        ?? ''
                    )
                );
            }
        }

        continue;
    }

    if (
        $tipoItem !==
        'message'
    ) {

        continue;
    }

    foreach (
        $itemPesquisa[
            'content'
        ]
        ?? []
        as $conteudoPesquisa
    ) {

        if (
            (
                $conteudoPesquisa[
                    'type'
                ]
                ?? ''
            ) !== 'output_text'
        ) {

            continue;
        }

        $pesquisaTexto .=
            (string) (
                $conteudoPesquisa[
                    'text'
                ]
                ?? ''
            );

        /*
         * Fallback: também tenta capturar URLs das
         * annotations da própria resposta textual.
         */
        foreach (
            $conteudoPesquisa[
                'annotations'
            ]
            ?? []
            as $annotation
        ) {

            if (
                !is_array(
                    $annotation
                )
            ) {

                continue;
            }

            $urlAnnotation =
                (string) (
                    $annotation[
                        'url'
                    ]
                    ?? $annotation[
                        'url_citation'
                    ][
                        'url'
                    ]
                    ?? ''
                );

            $titleAnnotation =
                (string) (
                    $annotation[
                        'title'
                    ]
                    ?? $annotation[
                        'url_citation'
                    ][
                        'title'
                    ]
                    ?? ''
                );

            foagAdicionarFontePesquisa(
                $fontesPesquisa,
                $urlsVistas,
                $urlAnnotation,
                $titleAnnotation
            );
        }
    }
}

$pesquisaTexto =
    trim(
        $pesquisaTexto
    );

if (
    $pesquisaTexto === ''
    ||
    count(
        $fontesPesquisa
    ) === 0
) {

    foagQuizResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A IA identificou o assunto, mas não encontrou fontes suficientes para ampliar o quiz. Tente novamente ou selecione um conteúdo mais específico.'
        ]
    );
}


// =========================================================
// CRIAR IDENTIFICADORES SEGUROS PARA AS FONTES
// =========================================================

$mapaFontes = [
    'MATERIAL' => [
        'titulo' =>
            'Conteúdo selecionado',

        'url' =>
            ''
    ]
];

$listaFontesPrompt =
    [];

foreach (
    $fontesPesquisa
    as $indiceFonte =>
    $fontePesquisa
) {

    $idFonte =
        'F'
        . (
            $indiceFonte + 1
        );

    $mapaFontes[
        $idFonte
    ] =
        $fontePesquisa;

    $listaFontesPrompt[] =
        $idFonte
        . ' | '
        . $fontePesquisa[
            'titulo'
        ]
        . ' | '
        . $fontePesquisa[
            'url'
        ];
}

$idsFontePermitidos =
    array_keys(
        $mapaFontes
    );

$idsFontesWeb =
    array_values(
        array_filter(
            $idsFontePermitidos,
            function (
                $idFonte
            ) {

                return $idFonte !==
                    'MATERIAL';
            }
        )
    );

$fontesPrompt =
    implode(
        "\n",
        $listaFontesPrompt
    );


// =========================================================
// CONFIGURAÇÕES PEDAGÓGICAS
// =========================================================

$rotuloDificuldade = [
    'easy' =>
        'fácil',

    'medium' =>
        'média',

    'hard' =>
        'difícil',

    'adaptive' =>
        'adaptativa'
];

$rotuloTipo = [
    'multiple' =>
        'somente múltipla escolha',

    'truefalse' =>
        'somente verdadeiro ou falso',

    'mixed' =>
        'mistura equilibrada de múltipla escolha e verdadeiro ou falso'
];

$instrucoes =
    'Você é o gerador de Quiz educacional do FOAG. '
    . 'O MATERIAL SELECIONADO mostra exatamente o que o estudante está estudando e deve ser a âncora temática do quiz. '
    . 'A PESQUISA COMPLEMENTAR foi feita na web a partir desse material e serve para ampliar o estudo com informações confiáveis relacionadas ao mesmo tema. '
    . 'Misture os dois níveis: aproximadamente 60% das questões devem nascer diretamente do material do aluno ou combinar material + pesquisa, e até 40% podem explorar informações complementares da pesquisa. '
    . 'Não fuja para assuntos apenas vagamente relacionados. Toda informação nova deve ajudar a aprofundar o conteúdo que já estava sendo estudado. '
    . 'Se a pesquisa indicar que alguma informação do material selecionado está incorreta ou desatualizada, não reforce o erro: use a fonte confiável e explique a correção pedagogicamente. '
    . 'Você pode reformular e combinar informações para testar compreensão, comparação, relação, aplicação e inferência. '
    . 'Não faça perguntas sobre o nome do arquivo, nome do baralho, título da anotação ou metadados, a menos que isso seja parte real do conteúdo estudado. '
    . 'Evite perguntas repetidas, triviais ou que entreguem a resposta no próprio enunciado. '
    . 'Cada questão deve ter somente UMA resposta inequivocamente correta. '
    . 'Para múltipla escolha, gere exatamente 4 alternativas plausíveis, distintas entre si e sem opções do tipo "todas as anteriores" ou "nenhuma das anteriores". '
    . 'Distratores devem ser plausíveis, mas claramente incorretos segundo o material selecionado; não invente um fato externo como distrator se isso puder tornar a questão ambígua. '
    . 'Para verdadeiro ou falso, as alternativas devem ser exatamente "Verdadeiro" e "Falso". '
    . 'A explicação deve ser curta, pedagógica e mostrar por que a resposta está correta com base no material. '
    . 'O campo topico deve identificar o conteúdo conceitual da questão, e não apenas repetir "Conteúdo selecionado". '
    . 'Para cada questão, informe origem como "material", "web" ou "misto". '
    . 'No campo fonte_id, use "MATERIAL" quando a questão depender apenas do conteúdo selecionado. '
    . 'Quando usar informação da pesquisa web, use exatamente um dos identificadores F1, F2, F3 etc. fornecidos na lista de fontes; escolha a fonte que realmente sustenta a informação adicional. '
    . 'Nunca invente URL, título de fonte ou identificador de fonte. '
    . 'O campo fonte deve resumir a origem de forma curta, por exemplo "Anotação + fonte complementar" ou "Fonte complementar". '
    . 'Além das questões, escolha de 3 a 4 FONTES PESQUISADAS que sejam especialmente boas para o aluno continuar estudando esse mesmo tema. '
    . 'Priorize páginas educacionais, institucionais, universitárias, governamentais, científicas ou de referência. '
    . 'Para cada recomendação, use somente um fonte_id F1, F2, F3 etc. existente e explique em uma frase curta por que aquele site é útil para estudar o assunto. '
    . 'Não recomende MATERIAL como site e não invente fontes que não estejam na lista pesquisada. '
    . 'Escreva tudo em português do Brasil. ';

if (
    $dificuldade ===
    'easy'
) {

    $instrucoes .=
        'DIFICULDADE FÁCIL: priorize reconhecimento, definição, associação e recuperação direta das ideias centrais. '
        . 'Não torne as alternativas óbvias por diferenças de tamanho ou linguagem. ';

} elseif (
    $dificuldade ===
    'medium'
) {

    $instrucoes .=
        'DIFICULDADE MÉDIA: priorize compreensão, relações entre conceitos, pequenas aplicações e distinção entre ideias próximas. '
        . 'Evite depender apenas de memorização literal. ';

} elseif (
    $dificuldade ===
    'hard'
) {

    $instrucoes .=
        'DIFICULDADE DIFÍCIL: exija análise, comparação, conexão de informações e inferências que possam ser justificadas pelo material. '
        . 'Use distratores próximos conceitualmente, mas mantenha uma única resposta correta. '
        . 'Não aumente a dificuldade usando conteúdo externo. ';

} else {

    $instrucoes .=
        'DIFICULDADE ADAPTATIVA: distribua aproximadamente 25% das questões como fáceis, 50% como médias e 25% como difíceis, '
        . 'começando mais acessível e aumentando gradualmente a exigência. '
        . 'Use o campo dificuldade de cada questão para informar easy, medium ou hard. ';
}

if (
    $tipo ===
    'multiple'
) {

    $instrucoes .=
        'TIPO: todas as questões devem ser de múltipla escolha. '
        . 'Varie naturalmente a posição da alternativa correta; não concentre respostas nas primeiras alternativas. ';

} elseif (
    $tipo ===
    'truefalse'
) {

    $instrucoes .=
        'TIPO: todas as questões devem ser de verdadeiro ou falso. '
        . 'BALANCEAMENTO OBRIGATÓRIO: entre as questões candidatas, gere quantidade semelhante de afirmações verdadeiras e falsas. '
        . 'Não concentre o gabarito em Verdadeiro. Produza falsidades plausíveis e claramente refutáveis pelo material. '
        . 'Não use um padrão previsível como V,F,V,F. ';

} else {

    $instrucoes .=
        'TIPO MISTURADO: misture múltipla escolha e verdadeiro ou falso em quantidades semelhantes. '
        . 'Nas questões de verdadeiro ou falso, equilibre respostas corretas entre Verdadeiro e Falso e não concentre o gabarito em Verdadeiro. ';
}

$quantidadeGeracao =
    $tipo === 'multiple'
        ? $quantidade
        : min(
            28,
            $quantidade + 4
        );

$instrucoes .=
    'Gere '
    . $quantidadeGeracao
    . ' questões candidatas. '
    . 'O servidor selecionará '
    . $quantidade
    . ' questões finais e fará um novo embaralhamento das alternativas. '
    . 'Antes de finalizar, verifique se não há duplicatas e se cada resposta pode ser comprovada pelo material selecionado.';


// =========================================================
// MATERIAL PARA A IA
// =========================================================

$materialJson =
    json_encode(
        $conteudos,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

$entrada =
    "MATÉRIA/FILTRO ESCOLHIDO: "
    . (
        $materiaSelecionada !== ''
            ? $materiaSelecionada
            : 'geral'
    )
    . "\n"
    . "QUESTÕES CANDIDATAS A GERAR: "
    . $quantidadeGeracao
    . "\n"
    . "QUESTÕES FINAIS DESEJADAS: "
    . $quantidade
    . "\n"
    . "DIFICULDADE: "
    . $rotuloDificuldade[
        $dificuldade
    ]
    . "\n"
    . "TIPO: "
    . $rotuloTipo[
        $tipo
    ]
    . "\n\n"
    . "MATERIAL SELECIONADO:\n"
    . $materialJson
    . "\n\n"
    . "PESQUISA COMPLEMENTAR NA WEB:\n"
    . $pesquisaTexto
    . "\n\n"
    . "FONTES PESQUISADAS — use estes IDs exatamente quando uma questão usar informação externa:\n"
    . $fontesPrompt;


// =========================================================
// STRUCTURED OUTPUT
// =========================================================

$questaoSchema = [
    'type' =>
        'object',

    'properties' => [
        'pergunta' => [
            'type' =>
                'string'
        ],

        'alternativas' => [
            'type' =>
                'array',

            'items' => [
                'type' =>
                    'string'
            ]
        ],

        'correta' => [
            'type' =>
                'integer'
        ],

        'explicacao' => [
            'type' =>
                'string'
        ],

        'topico' => [
            'type' =>
                'string'
        ],

        'tipo' => [
            'type' =>
                'string',

            'enum' => [
                'multiple',
                'truefalse'
            ]
        ],

        'dificuldade' => [
            'type' =>
                'string',

            'enum' => [
                'easy',
                'medium',
                'hard'
            ]
        ],

        'fonte' => [
            'type' =>
                'string'
        ],

        'origem' => [
            'type' =>
                'string',

            'enum' => [
                'material',
                'web',
                'misto'
            ]
        ],

        'fonte_id' => [
            'type' =>
                'string',

            'enum' =>
                $idsFontePermitidos
        ]
    ],

    'required' => [
        'pergunta',
        'alternativas',
        'correta',
        'explicacao',
        'topico',
        'tipo',
        'dificuldade',
        'fonte',
        'origem',
        'fonte_id'
    ],

    'additionalProperties' =>
        false
];

$siteRecomendadoSchema = [
    'type' =>
        'object',

    'properties' => [
        'fonte_id' => [
            'type' =>
                'string',

            'enum' =>
                $idsFontesWeb
        ],

        'motivo' => [
            'type' =>
                'string'
        ]
    ],

    'required' => [
        'fonte_id',
        'motivo'
    ],

    'additionalProperties' =>
        false
];

$schema = [
    'type' =>
        'object',

    'properties' => [
        'questoes' => [
            'type' =>
                'array',

            'items' =>
                $questaoSchema
        ],

        'sites_recomendados' => [
            'type' =>
                'array',

            'items' =>
                $siteRecomendadoSchema,

            'minItems' =>
                3,

            'maxItems' =>
                4
        ]
    ],

    'required' => [
        'questoes',
        'sites_recomendados'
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
            'low'
    ],

    'instructions' =>
        $instrucoes,

    'input' =>
        $entrada,

    'max_output_tokens' =>
        min(
            7000,
            500 +
            (
                $quantidadeGeracao *
                300
            )
        ),

    'text' => [
        'verbosity' =>
            'low',

        'format' => [
            'type' =>
                'json_schema',

            'name' =>
                'quiz_foag',

            'description' =>
                'Questões de estudo ancoradas no conteúdo selecionado e enriquecidas por pesquisa web relacionada ao mesmo tema.',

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

    foagQuizResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível preparar o quiz para a IA.'
        ]
    );
}


// =========================================================
// CHAMADA À RESPONSES API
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

    foagQuizResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível conectar à OpenAI. '
                . (
                    $erro !== ''
                        ? $erro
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

    foagQuizResponder(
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
            'A OpenAI recusou a chave da API. Verifique a configuração do servidor.';

    } elseif (
        $status === 429
    ) {

        $mensagem =
            'O limite da API foi atingido temporariamente ou os créditos disponíveis acabaram.';

    } elseif (
        $status >= 500
    ) {

        $mensagem =
            'A OpenAI está temporariamente indisponível. Tente novamente em instantes.';

    } elseif (
        $mensagem === ''
    ) {

        $mensagem =
            'Não foi possível gerar o quiz.'
            ;
    }

    foagQuizResponder(
        (
            $status >= 400 &&
            $status <= 599
        )
            ? $status
            : 502,

        [
            'sucesso' => false,
            'mensagem' =>
                $mensagem
        ]
    );
}


// =========================================================
// EXTRAIR OUTPUT_TEXT
// =========================================================

$outputText =
    '';

$recusado =
    false;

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

        $tipoOutput =
            $conteudo[
                'type'
            ]
            ?? '';

        if (
            $tipoOutput ===
            'refusal'
        ) {

            $recusado =
                true;

        } elseif (
            $tipoOutput ===
            'output_text'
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

if (
    $recusado
) {

    foagQuizResponder(
        422,
        [
            'sucesso' => false,
            'mensagem' =>
                'A IA não conseguiu montar um quiz com esse conteúdo. Tente selecionar outro material.'
        ]
    );
}

$outputText =
    trim(
        $outputText
    );

if (
    $outputText === ''
) {

    foagQuizResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A IA não retornou questões. Tente novamente.'
        ]
    );
}

$saida =
    json_decode(
        $outputText,
        true
    );

$questoesRecebidas =
    is_array(
        $saida[
            'questoes'
        ]
        ?? null
    )
        ? $saida[
            'questoes'
        ]
        : [];

$sitesRecebidos =
    is_array(
        $saida[
            'sites_recomendados'
        ]
        ?? null
    )
        ? $saida[
            'sites_recomendados'
        ]
        : [];

$sitesRecomendados =
    [];

$sitesVistos =
    [];

foreach (
    $sitesRecebidos
    as $site
) {

    if (
        !is_array(
            $site
        )
    ) {

        continue;
    }

    $fonteIdSite =
        trim(
            (string) (
                $site[
                    'fonte_id'
                ]
                ?? ''
            )
        );

    $motivoSite =
        trim(
            (string) (
                $site[
                    'motivo'
                ]
                ?? ''
            )
        );

    if (
        $fonteIdSite === ''
        ||
        $fonteIdSite === 'MATERIAL'
        ||
        !isset(
            $mapaFontes[
                $fonteIdSite
            ]
        )
        ||
        isset(
            $sitesVistos[
                $fonteIdSite
            ]
        )
    ) {

        continue;
    }

    $fonteSite =
        $mapaFontes[
            $fonteIdSite
        ];

    $urlSite =
        trim(
            (string) (
                $fonteSite[
                    'url'
                ]
                ?? ''
            )
        );

    if (
        $urlSite === ''
        ||
        !preg_match(
            '#^https?://#i',
            $urlSite
        )
    ) {

        continue;
    }

    $sitesVistos[
        $fonteIdSite
    ] =
        true;

    $hostSite =
        (string) parse_url(
            $urlSite,
            PHP_URL_HOST
        );

    $hostSite =
        preg_replace(
            '/^www\./i',
            '',
            $hostSite
        );

    $sitesRecomendados[] = [
        'titulo' =>
            mb_substr(
                trim(
                    (string) (
                        $fonteSite[
                            'titulo'
                        ]
                        ?? $hostSite
                    )
                ),
                0,
                220
            ),

        'dominio' =>
            mb_substr(
                $hostSite,
                0,
                180
            ),

        'url' =>
            $urlSite,

        'motivo' =>
            mb_substr(
                $motivoSite !== ''
                    ? $motivoSite
                    : 'Fonte complementar útil para aprofundar o conteúdo estudado.',
                0,
                420
            )
    ];

    if (
        count(
            $sitesRecomendados
        ) >= 4
    ) {

        break;
    }
}

/*
 * Se a IA recomendar menos de três, completa com outras
 * fontes reais que já foram consultadas na pesquisa.
 */
if (
    count(
        $sitesRecomendados
    ) < 3
) {

    foreach (
        $fontesPesquisa
        as $indiceFonte =>
        $fontePesquisa
    ) {

        $idFonteFallback =
            'F'
            . (
                $indiceFonte + 1
            );

        if (
            isset(
                $sitesVistos[
                    $idFonteFallback
                ]
            )
        ) {

            continue;
        }

        $urlFallback =
            trim(
                (string) (
                    $fontePesquisa[
                        'url'
                    ]
                    ?? ''
                )
            );

        if (
            $urlFallback === ''
            ||
            !preg_match(
                '#^https?://#i',
                $urlFallback
            )
        ) {

            continue;
        }

        $hostFallback =
            (string) parse_url(
                $urlFallback,
                PHP_URL_HOST
            );

        $hostFallback =
            preg_replace(
                '/^www\./i',
                '',
                $hostFallback
            );

        $sitesVistos[
            $idFonteFallback
        ] =
            true;

        $sitesRecomendados[] = [
            'titulo' =>
                mb_substr(
                    trim(
                        (string) (
                            $fontePesquisa[
                                'titulo'
                            ]
                            ?? $hostFallback
                        )
                    ),
                    0,
                    220
                ),

            'dominio' =>
                mb_substr(
                    $hostFallback,
                    0,
                    180
                ),

            'url' =>
                $urlFallback,

            'motivo' =>
                'Fonte consultada pela IA durante a pesquisa do tema e útil para continuar a revisão.'
        ];

        if (
            count(
                $sitesRecomendados
            ) >= 3
        ) {

            break;
        }
    }
}


// =========================================================
// VALIDAÇÃO FINAL DAS QUESTÕES
// =========================================================

$questoes =
    [];

$perguntasVistas =
    [];

foreach (
    $questoesRecebidas
    as $indice =>
    $questao
) {

    if (
        !is_array(
            $questao
        )
    ) {

        continue;
    }

    $pergunta =
        trim(
            (string) (
                $questao[
                    'pergunta'
                ]
                ?? ''
            )
        );

    $alternativasOriginais =
        $questao[
            'alternativas'
        ]
        ?? [];

    $tipoQuestao =
        trim(
            (string) (
                $questao[
                    'tipo'
                ]
                ?? 'multiple'
            )
        );

    $dificuldadeQuestao =
        trim(
            (string) (
                $questao[
                    'dificuldade'
                ]
                ?? (
                    $dificuldade ===
                    'adaptive'
                        ? 'medium'
                        : $dificuldade
                )
            )
        );

    if (
        $pergunta === ''
        ||
        !is_array(
            $alternativasOriginais
        )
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

    $alternativas =
        [];

    foreach (
        $alternativasOriginais
        as $alternativa
    ) {

        $textoAlternativa =
            trim(
                (string) $alternativa
            );

        if (
            $textoAlternativa === ''
        ) {

            continue;
        }

        $alternativas[] =
            mb_substr(
                $textoAlternativa,
                0,
                1000
            );
    }

    if (
        $tipoQuestao ===
        'truefalse'
    ) {

        $alternativas = [
            'Verdadeiro',
            'Falso'
        ];

    } elseif (
        count(
            $alternativas
        ) !== 4
    ) {

        continue;
    }

    if (
        !in_array(
            $tipoQuestao,
            [
                'multiple',
                'truefalse'
            ],
            true
        )
    ) {

        continue;
    }

    if (
        !in_array(
            $dificuldadeQuestao,
            [
                'easy',
                'medium',
                'hard'
            ],
            true
        )
    ) {

        $dificuldadeQuestao =
            $dificuldade ===
            'adaptive'
                ? 'medium'
                : $dificuldade;
    }

    $correta =
        (int) (
            $questao[
                'correta'
            ]
            ?? -1
        );

    if (
        $correta < 0
        ||
        $correta >=
        count(
            $alternativas
        )
    ) {

        continue;
    }

    if (
        $tipo ===
        'multiple'
        &&
        $tipoQuestao !==
        'multiple'
    ) {

        continue;
    }

    if (
        $tipo ===
        'truefalse'
        &&
        $tipoQuestao !==
        'truefalse'
    ) {

        continue;
    }

    $explicacao =
        trim(
            (string) (
                $questao[
                    'explicacao'
                ]
                ?? ''
            )
        );

    $topico =
        trim(
            (string) (
                $questao[
                    'topico'
                ]
                ?? 'Conteúdo selecionado'
            )
        );

    $fonte =
        trim(
            (string) (
                $questao[
                    'fonte'
                ]
                ?? 'Conteúdo selecionado'
            )
        );

    $origem =
        trim(
            (string) (
                $questao[
                    'origem'
                ]
                ?? 'material'
            )
        );

    if (
        !in_array(
            $origem,
            [
                'material',
                'web',
                'misto'
            ],
            true
        )
    ) {

        $origem =
            'material';
    }

    $fonteId =
        trim(
            (string) (
                $questao[
                    'fonte_id'
                ]
                ?? 'MATERIAL'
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
            'MATERIAL';
    }

    if (
        $origem === 'material'
    ) {

        $fonteId =
            'MATERIAL';
    }

    /*
     * Se a questão disser que usa web/misto, ela precisa
     * apontar para uma fonte real da pesquisa. Caso contrário
     * a questão é descartada para não exibir informação web
     * sem citação.
     */
    if (
        in_array(
            $origem,
            [
                'web',
                'misto'
            ],
            true
        )
        &&
        $fonteId === 'MATERIAL'
    ) {

        continue;
    }

    $fonteDetalhe =
        $mapaFontes[
            $fonteId
        ];

    $perguntasVistas[
        $assinatura
    ] =
        true;

    $questoes[] = [
        'id' =>
            'ai_'
            . (
                count(
                    $questoes
                ) + 1
            )
            . '_'
            . bin2hex(
                random_bytes(
                    3
                )
            ),

        'question' =>
            mb_substr(
                $pergunta,
                0,
                1600
            ),

        'options' =>
            $alternativas,

        'correctIndex' =>
            $correta,

        'correctText' =>
            $alternativas[
                $correta
            ],

        'explanation' =>
            mb_substr(
                $explicacao !== ''
                    ? $explicacao
                    : 'Revise o conteúdo selecionado para confirmar a resposta.',
                0,
                1800
            ),

        'topic' =>
            mb_substr(
                $topico,
                0,
                180
            ),

        'type' =>
            $tipoQuestao,

        'difficulty' =>
            $dificuldadeQuestao,

        'source' =>
            mb_substr(
                $fonte,
                0,
                220
            ),

        'sourceType' =>
            $origem,

        'sourceTitle' =>
            mb_substr(
                (string) (
                    $fonteDetalhe[
                        'titulo'
                    ]
                    ?? ''
                ),
                0,
                220
            ),

        'sourceUrl' =>
            (string) (
                $fonteDetalhe[
                    'url'
                ]
                ?? ''
            )
    ];

}

// =========================================================
// SELEÇÃO BALANCEADA E EMBARALHAMENTO
// =========================================================

$multiplas =
    [];

$verdadeiras =
    [];

$falsas =
    [];

foreach (
    $questoes
    as $questaoNormalizada
) {

    if (
        (
            $questaoNormalizada[
                'type'
            ]
            ?? ''
        ) === 'multiple'
    ) {

        $multiplas[] =
            $questaoNormalizada;

        continue;
    }

    if (
        (
            $questaoNormalizada[
                'type'
            ]
            ?? ''
        ) === 'truefalse'
    ) {

        if (
            (
                $questaoNormalizada[
                    'correctIndex'
                ]
                ?? -1
            ) === 0
        ) {

            $verdadeiras[] =
                $questaoNormalizada;

        } elseif (
            (
                $questaoNormalizada[
                    'correctIndex'
                ]
                ?? -1
            ) === 1
        ) {

            $falsas[] =
                $questaoNormalizada;
        }
    }
}

shuffle(
    $multiplas
);

shuffle(
    $verdadeiras
);

shuffle(
    $falsas
);


function foagSelecionarVFBalanceado(
    array &$verdadeiras,
    array &$falsas,
    int $quantidade
): array {

    if (
        $quantidade <= 0
    ) {

        return [];
    }

    $alvoVerdadeiro =
        intdiv(
            $quantidade,
            2
        );

    $alvoFalso =
        $quantidade -
        $alvoVerdadeiro;

    /*
     * Quando a quantidade é ímpar, alterna aleatoriamente
     * qual resposta fica com uma questão a mais.
     */
    if (
        $quantidade % 2 === 1
        &&
        random_int(
            0,
            1
        ) === 1
    ) {

        [
            $alvoVerdadeiro,
            $alvoFalso
        ] = [
            $alvoFalso,
            $alvoVerdadeiro
        ];
    }

    $selecionadas =
        [];

    while (
        $alvoVerdadeiro > 0
        &&
        count(
            $verdadeiras
        ) > 0
    ) {

        $selecionadas[] =
            array_shift(
                $verdadeiras
            );

        $alvoVerdadeiro--;
    }

    while (
        $alvoFalso > 0
        &&
        count(
            $falsas
        ) > 0
    ) {

        $selecionadas[] =
            array_shift(
                $falsas
            );

        $alvoFalso--;
    }

    /*
     * Só completa de um lado se a IA realmente não tiver
     * entregue candidatos suficientes do outro.
     */
    while (
        count(
            $selecionadas
        ) < $quantidade
        &&
        (
            count(
                $verdadeiras
            ) > 0
            ||
            count(
                $falsas
            ) > 0
        )
    ) {

        if (
            count(
                $verdadeiras
            ) >
            count(
                $falsas
            )
        ) {

            $selecionadas[] =
                array_shift(
                    $verdadeiras
                );

        } elseif (
            count(
                $falsas
            ) > 0
        ) {

            $selecionadas[] =
                array_shift(
                    $falsas
                );

        } else {

            $selecionadas[] =
                array_shift(
                    $verdadeiras
                );
        }
    }

    shuffle(
        $selecionadas
    );

    return $selecionadas;
}


$questoesFinais =
    [];

if (
    $tipo ===
    'multiple'
) {

    $questoesFinais =
        array_slice(
            $multiplas,
            0,
            $quantidade
        );

} elseif (
    $tipo ===
    'truefalse'
) {

    $questoesFinais =
        foagSelecionarVFBalanceado(
            $verdadeiras,
            $falsas,
            $quantidade
        );

} else {

    $alvoVF =
        intdiv(
            $quantidade,
            2
        );

    if (
        $quantidade % 2 === 1
        &&
        random_int(
            0,
            1
        ) === 1
    ) {

        $alvoVF++;
    }

    $alvoMultipla =
        $quantidade -
        $alvoVF;

    $questoesFinais =
        array_slice(
            $multiplas,
            0,
            $alvoMultipla
        );

    $questoesFinais =
        array_merge(
            $questoesFinais,
            foagSelecionarVFBalanceado(
                $verdadeiras,
                $falsas,
                $alvoVF
            )
        );

    /*
     * Caso faltem candidatos de um dos tipos, completa
     * somente com perguntas válidas ainda não selecionadas.
     */
    if (
        count(
            $questoesFinais
        ) < $quantidade
    ) {

        $idsUsados =
            [];

        foreach (
            $questoesFinais
            as $itemSelecionado
        ) {

            $idsUsados[
                $itemSelecionado[
                    'id'
                ]
            ] =
                true;
        }

        $restantes =
            array_merge(
                $multiplas,
                $verdadeiras,
                $falsas
            );

        shuffle(
            $restantes
        );

        foreach (
            $restantes
            as $itemRestante
        ) {

            if (
                isset(
                    $idsUsados[
                        $itemRestante[
                            'id'
                        ]
                    ]
                )
            ) {

                continue;
            }

            $questoesFinais[] =
                $itemRestante;

            $idsUsados[
                $itemRestante[
                    'id'
                ]
            ] =
                true;

            if (
                count(
                    $questoesFinais
                ) >= $quantidade
            ) {

                break;
            }
        }
    }
}


// =========================================================
// MÚLTIPLA ESCOLHA: GABARITO DISTRIBUÍDO ENTRE A/B/C/D
// =========================================================

$indicesMultipla =
    [];

foreach (
    $questoesFinais
    as $indice =>
    $item
) {

    if (
        (
            $item[
                'type'
            ]
            ?? ''
        ) === 'multiple'
    ) {

        $indicesMultipla[] =
            $indice;
    }
}

$posicoesCorretas =
    [];

while (
    count(
        $posicoesCorretas
    ) <
    count(
        $indicesMultipla
    )
) {

    $ciclo = [
        0,
        1,
        2,
        3
    ];

    shuffle(
        $ciclo
    );

    foreach (
        $ciclo
        as $posicao
    ) {

        $posicoesCorretas[] =
            $posicao;

        if (
            count(
                $posicoesCorretas
            ) >=
            count(
                $indicesMultipla
            )
        ) {

            break;
        }
    }
}

foreach (
    $indicesMultipla
    as $ordem =>
    $indiceQuestao
) {

    $item =
        $questoesFinais[
            $indiceQuestao
        ];

    $indiceCorretoAtual =
        (int) $item[
            'correctIndex'
        ];

    $opcoes =
        $item[
            'options'
        ];

    $textoCorreto =
        $opcoes[
            $indiceCorretoAtual
        ];

    $incorretas =
        [];

    foreach (
        $opcoes
        as $indiceOpcao =>
        $textoOpcao
    ) {

        if (
            $indiceOpcao ===
            $indiceCorretoAtual
        ) {

            continue;
        }

        $incorretas[] =
            $textoOpcao;
    }

    shuffle(
        $incorretas
    );

    $novaPosicao =
        $posicoesCorretas[
            $ordem
        ];

    $novasOpcoes =
        $incorretas;

    array_splice(
        $novasOpcoes,
        $novaPosicao,
        0,
        [
            $textoCorreto
        ]
    );

    $questoesFinais[
        $indiceQuestao
    ][
        'options'
    ] =
        $novasOpcoes;

    $questoesFinais[
        $indiceQuestao
    ][
        'correctIndex'
    ] =
        $novaPosicao;

    $questoesFinais[
        $indiceQuestao
    ][
        'correctText'
    ] =
        $textoCorreto;
}

/*
 * Embaralha a ordem das perguntas depois de equilibrar
 * tipos e gabaritos.
 */
shuffle(
    $questoesFinais
);

$questoes =
    array_slice(
        $questoesFinais,
        0,
        $quantidade
);


if (
    count(
        $questoes
    ) <
    max(
        3,
        min(
            $quantidade,
            5
        )
    )
) {

    foagQuizResponder(
        502,
        [
            'sucesso' => false,
            'mensagem' =>
                'A IA não conseguiu gerar questões suficientes com qualidade a partir desse material. Selecione mais conteúdo ou tente novamente.'
        ]
    );
}


// =========================================================
// SUCESSO
// =========================================================

foagQuizResponder(
    200,
    [
        'sucesso' =>
            true,

        'questoes' =>
            $questoes,

        'sites_recomendados' =>
            $sitesRecomendados,

        'meta' => [
            'solicitadas' =>
                $quantidade,

            'geradas' =>
                count(
                    $questoes
                ),

            'modelo' =>
                'gpt-6-luna',

            'pesquisa_web' =>
                true,

            'fontes_pesquisadas' =>
                count(
                    $fontesPesquisa
                )
        ]
    ]
);
