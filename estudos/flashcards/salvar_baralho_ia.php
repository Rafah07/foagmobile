<?php
require_once __DIR__ . '/../../includes/foag_flashcards_documento.php';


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


$codigoUsuario =
    $_SESSION[
        'codigo_usuario'
    ];

$baseJsonDir =
    __DIR__
    . '/../../json/usuarios';

$pastaUsuario =
    $baseJsonDir
    . '/'
    . $codigoUsuario;

if (
    !is_dir(
        $pastaUsuario
    )
) {

    foagResponder(
        404,
        [
            'sucesso' => false,
            'mensagem' =>
                'Pasta do usuário não encontrada.'
        ]
    );
}


$arquivoMaterias =
    $pastaUsuario
    . '/materias.json';

$arquivoFlashcards =
    $pastaUsuario
    . '/flashcards.json';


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


$materiaNome =
    trim(
        (string) (
            $input[
                'materia'
            ]
            ?? ''
        )
    );

$nome =
    trim(
        (string) (
            $input[
                'nome'
            ]
            ?? ''
        )
    );

$descricao =
    trim(
        (string) (
            $input[
                'descricao'
            ]
            ?? ''
        )
    );

$cartoesRecebidos =
    $input[
        'cartoes'
    ]
    ?? [];

$fontesRecebidas =
    $input[
        'fontes'
    ]
    ?? [];


if (
    $materiaNome === ''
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
    $nome === ''
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Dê um nome ao baralho.'
        ]
    );
}

if (
    mb_strlen(
        $nome
    ) > 60
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'O nome do baralho é muito grande.'
        ]
    );
}

if (
    mb_strlen(
        $descricao
    ) > 180
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'A descrição é muito grande.'
        ]
    );
}

if (
    !is_array(
        $cartoesRecebidos
    )
    ||
    count(
        $cartoesRecebidos
    ) === 0
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'O baralho precisa ter pelo menos um cartão.'
        ]
    );
}

if (
    count(
        $cartoesRecebidos
    ) > 60
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'O baralho possui cartões demais.'
        ]
    );
}


if (
    !file_exists(
        $arquivoMaterias
    )
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Nenhuma matéria foi cadastrada.'
        ]
    );
}

$materiasData =
    json_decode(
        file_get_contents(
            $arquivoMaterias
        ),
        true
    );

$materiaEncontrada =
    null;

foreach (
    $materiasData[
        'materias'
    ]
    ?? []
    as $materia
) {

    if (
        mb_strtolower(
            trim(
                (string) (
                    $materia[
                        'nome'
                    ]
                    ?? ''
                )
            )
        )
        ===
        mb_strtolower(
            $materiaNome
        )
    ) {

        $materiaEncontrada =
            $materia;

        break;
    }
}

if (
    !$materiaEncontrada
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


$cor =
    $materiaEncontrada[
        'cor'
    ]
    ?? '#38a5ff';

$icone =
    $materiaEncontrada[
        'icone'
    ]
    ?? 'fa-book';

if (
    !preg_match(
        '/^#[0-9A-Fa-f]{6}$/',
        (string) $cor
    )
) {

    $cor =
        '#38a5ff';
}


if (
    file_exists(
        $arquivoFlashcards
    )
) {

    $flashcardsData =
        json_decode(
            file_get_contents(
                $arquivoFlashcards
            ),
            true
        );

} else {

    $flashcardsData = [
        'baralhos' => []
    ];
}

if (
    !is_array(
        $flashcardsData
    )
) {

    $flashcardsData = [
        'baralhos' => []
    ];
}

if (
    !isset(
        $flashcardsData[
            'baralhos'
        ]
    )
    ||
    !is_array(
        $flashcardsData[
            'baralhos'
        ]
    )
) {

    $flashcardsData[
        'baralhos'
    ] =
        [];
}


foreach (
    $flashcardsData[
        'baralhos'
    ]
    as $baralho
) {

    if (
        mb_strtolower(
            trim(
                (string) (
                    $baralho[
                        'nome'
                    ]
                    ?? ''
                )
            )
        )
        ===
        mb_strtolower(
            $nome
        )
        &&
        mb_strtolower(
            trim(
                (string) (
                    $baralho[
                        'materia'
                    ]
                    ?? ''
                )
            )
        )
        ===
        mb_strtolower(
            $materiaNome
        )
    ) {

        foagResponder(
            409,
            [
                'sucesso' => false,
                'mensagem' =>
                    'Já existe um baralho com esse nome nessa matéria. Altere o nome na prévia.'
            ]
        );
    }
}


try {

    $idBaralho =
        'BAR_'
        . strtoupper(
            bin2hex(
                random_bytes(
                    4
                )
            )
        );

} catch (
    Exception $e
) {

    $idBaralho =
        'BAR_'
        . strtoupper(
            uniqid()
        );
}


$cartoes =
    [];

$perguntasVistas =
    [];

foreach (
    $cartoesRecebidos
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
        trim(
            (string) (
                $card[
                    'pergunta'
                ]
                ?? ''
            )
        );

    $resposta =
        trim(
            (string) (
                $card[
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

    if (
        mb_strlen(
            $pergunta
        ) > 500
        ||
        mb_strlen(
            $resposta
        ) > 1000
    ) {

        foagResponder(
            400,
            [
                'sucesso' => false,
                'mensagem' =>
                    'Um dos cartões ultrapassa o limite permitido.'
            ]
        );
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

    try {

        $idCartao =
            'CAR_'
            . strtoupper(
                bin2hex(
                    random_bytes(
                        4
                    )
                )
            );

    } catch (
        Exception $e
    ) {

        $idCartao =
            'CAR_'
            . strtoupper(
                uniqid()
            );
    }

    $fonteTitulo =
        mb_substr(
            trim(
                (string) (
                    $card[
                        'fonte_titulo'
                    ]
                    ?? ''
                )
            ),
            0,
            220
        );

    $fonteUrl =
        trim(
            (string) (
                $card[
                    'fonte_url'
                ]
                ?? ''
            )
        );

    if (
        $fonteUrl !== ''
        &&
        !preg_match(
            '#^https?://#i',
            $fonteUrl
        )
    ) {

        $fonteUrl =
            '';
    }

    $novoCartao = [
        'id' =>
            $idCartao,

        'pergunta' =>
            $pergunta,

        'resposta' =>
            $resposta,

        'acertos' =>
            0,

        'erros' =>
            0,

        'revisoes' =>
            [],

        'criado_em' =>
            date(
                'Y-m-d H:i:s'
            )
    ];

    if (
        $fonteUrl !== ''
    ) {

        $novoCartao[
            'fonte_titulo'
        ] =
            $fonteTitulo;

        $novoCartao[
            'fonte_url'
        ] =
            $fonteUrl;
    }

    $cartoes[] =
        $novoCartao;
}


if (
    count(
        $cartoes
    ) === 0
) {

    foagResponder(
        400,
        [
            'sucesso' => false,
            'mensagem' =>
                'Nenhum cartão válido foi encontrado.'
        ]
    );
}


$fontes =
    [];

if (
    is_array(
        $fontesRecebidas
    )
) {

    foreach (
        array_slice(
            $fontesRecebidas,
            0,
            10
        )
        as $fonte
    ) {

        if (
            !is_array(
                $fonte
            )
        ) {

            continue;
        }

        $url =
            trim(
                (string) (
                    $fonte[
                        'url'
                    ]
                    ?? ''
                )
            );

        if (
            !preg_match(
                '#^https?://#i',
                $url
            )
        ) {

            continue;
        }

        $fontes[] = [
            'titulo' =>
                mb_substr(
                    trim(
                        (string) (
                            $fonte[
                                'titulo'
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
    }
}


$novoBaralho = [
    'id' =>
        $idBaralho,

    'nome' =>
        $nome,

    'materia' =>
        $materiaNome,

    'descricao' =>
        $descricao,

    'cor' =>
        $cor,

    'icone' =>
        $icone,

    'cartoes' =>
        $cartoes,

    'estatisticas' => [
        'acertos' =>
            0,

        'erros' =>
            0,

        'revisoes' =>
            0
    ],

    'gerado_por_ia' =>
        true,

    'criado_em' =>
        date(
            'Y-m-d H:i:s'
        )
];

if (
    count(
        $fontes
    ) > 0
) {

    $novoBaralho[
        'fontes_ia'
    ] =
        $fontes;
}


$flashcardsData = foag_flash_ler($codigoUsuario,$arquivoFlashcards);

$flashcardsData[
    'baralhos'
][] =
    $novoBaralho;

$json =
    json_encode(
        $flashcardsData,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

if (
    $json === false
) {

    foagResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'Erro ao preparar os dados do baralho.'
        ]
    );
}

if (
    foag_flash_salvar($codigoUsuario, $arquivoFlashcards, $json) === false
) {

    foagResponder(
        500,
        [
            'sucesso' => false,
            'mensagem' =>
                'Não foi possível salvar o baralho.'
        ]
    );
}


// ======================================
// RECOMPENSAS
// ======================================

$estrelasGanhas =
    0;

$recompensas =
    [];

$arquivoEstrelas =
    __DIR__
    . '/../../estrelas/adicionar_estrelas.php';

if (
    file_exists(
        $arquivoEstrelas
    )
) {

    require_once
        $arquivoEstrelas;

    if (
        function_exists(
            'adicionarEstrelas'
        )
    ) {

        $totalCartoes =
            count(
                $cartoes
            );

        if (
            $totalCartoes >= 15
        ) {

            $ganhou15 =
                adicionarEstrelas(
                    $codigoUsuario,
                    'flashcards',
                    'Baralho “'
                        . $nome
                        . '” alcançou 15 cartões',
                    5,
                    'flashcards_baralho_15_'
                        . $idBaralho
                );

            if (
                $ganhou15
            ) {

                $estrelasGanhas +=
                    5;

                $recompensas[] = [
                    'tipo' =>
                        'baralho_15',

                    'marco' =>
                        15,

                    'estrelas' =>
                        5
                ];
            }
        }

        if (
            $totalCartoes >= 31
        ) {

            $ganhou31 =
                adicionarEstrelas(
                    $codigoUsuario,
                    'flashcards',
                    'Baralho “'
                        . $nome
                        . '” ultrapassou 30 cartões',
                    5,
                    'flashcards_baralho_31_'
                        . $idBaralho
                );

            if (
                $ganhou31
            ) {

                $estrelasGanhas +=
                    5;

                $recompensas[] = [
                    'tipo' =>
                        'baralho_31',

                    'marco' =>
                        31,

                    'estrelas' =>
                        5
                ];
            }
        }
    }
}


foagResponder(
    200,
    [
        'sucesso' =>
            true,

        'mensagem' =>
            'Baralho criado com sucesso.',

        'baralho' =>
            $novoBaralho,

        'pontos' => [
            'estrelas' =>
                $estrelasGanhas,

            'total_cartoes' =>
                count(
                    $cartoes
                ),

            'recompensas' =>
                $recompensas
        ]
    ]
);
