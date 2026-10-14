<?php
require_once __DIR__ . '/../includes/foag_flashcards_documento.php';

session_start();
// FOAG MySQL - Estudos 6A (mantem JSON como espelho temporario).
require_once __DIR__ . '/../includes/foag_estudos_documentos.php';


header('Content-Type: application/json; charset=utf-8');

// ==============================
// PADRONIZAR NOME DA MATÉRIA
// ==============================

function foagPadronizarNomeMateria(
    string $nome
): string {

    $nome =
        trim(
            preg_replace(
                '/\s+/u',
                ' ',
                $nome
            )
            ?? $nome
        );

    if (
        $nome === ''
    ) {
        return '';
    }

    $primeiraLetra =
        mb_strtoupper(
            mb_substr(
                $nome,
                0,
                1,
                'UTF-8'
            ),
            'UTF-8'
        );

    $restante =
        mb_substr(
            $nome,
            1,
            null,
            'UTF-8'
        );

    return
        $primeiraLetra
        . $restante;
}


// ==============================
// CHAVE DE ORDENAÇÃO A-Z
// ==============================

function foagChaveOrdenacaoMateria(
    string $nome
): string {

    $nome =
        mb_strtolower(
            trim(
                $nome
            ),
            'UTF-8'
        );

    if (
        function_exists(
            'iconv'
        )
    ) {

        $semAcentos =
            iconv(
                'UTF-8',
                'ASCII//TRANSLIT//IGNORE',
                $nome
            );

        if (
            is_string(
                $semAcentos
            )
            &&
            $semAcentos !== ''
        ) {

            $nome =
                $semAcentos;
        }
    }

    return $nome;
}


// ==============================
// ORDENAR MATÉRIAS A-Z
// ==============================

function foagOrdenarMaterias(
    array &$materias
): void {

    usort(
        $materias,
        function (
            array $a,
            array $b
        ): int {

            $nomeA =
                foagChaveOrdenacaoMateria(
                    (string) (
                        $a['nome']
                        ?? ''
                    )
                );

            $nomeB =
                foagChaveOrdenacaoMateria(
                    (string) (
                        $b['nome']
                        ?? ''
                    )
                );

            $comparacao =
                strnatcasecmp(
                    $nomeA,
                    $nomeB
                );

            if (
                $comparacao !== 0
            ) {
                return $comparacao;
            }

            return
                strcmp(
                    (string) (
                        $a['id']
                        ?? ''
                    ),
                    (string) (
                        $b['id']
                        ?? ''
                    )
                );
        }
    );
}


if (empty($_SESSION['codigo_usuario'])) {
    http_response_code(401);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Usuário não autenticado.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Método não permitido.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$codigoUsuario = $_SESSION['codigo_usuario'];

$pastaUsuario =
    __DIR__ .
    '/../json/usuarios/' .
    $codigoUsuario;

$arquivoMaterias =
    $pastaUsuario .
    '/materias.json';

if (!is_dir($pastaUsuario)) {
    http_response_code(404);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Pasta do usuário não encontrada.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$entrada =
    json_decode(
        file_get_contents('php://input'),
        true
    );

if (!is_array($entrada)) {
    http_response_code(400);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Dados inválidos.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$id =
    trim(
        (string)(
            $entrada['id'] ??
            ''
        )
    );

$nome =
    foagPadronizarNomeMateria(
        (string)(
            $entrada['nome'] ??
            ''
        )
    );

$cor =
    trim(
        (string)(
            $entrada['cor'] ??
            '#94a3b8'
        )
    );

$icone =
    trim(
        (string)(
            $entrada['icone'] ??
            'fa-circle-question'
        )
    );

if ($id === '') {
    http_response_code(400);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'ID da matéria não informado.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

if ($nome === '') {
    http_response_code(400);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Informe o nome da matéria.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

if (mb_strlen($nome) > 50) {
    http_response_code(400);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'O nome da matéria deve ter no máximo 50 caracteres.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

if (
    !preg_match(
        '/^#[0-9A-Fa-f]{6}$/',
        $cor
    )
) {
    $cor = '#94a3b8';
}

if (
    !preg_match(
        '/^fa-[a-z0-9-]+$/',
        $icone
    )
) {
    $icone =
        'fa-circle-question';
}

$materiasData = [
    'materias' => []
];

if (file_exists($arquivoMaterias)) {
    $dados =
        json_decode(
            foag_est_ler_texto($codigoUsuario, 'materias', $arquivoMaterias),
            true
        );

    if (is_array($dados)) {
        $materiasData =
            $dados;
    }
}

if (
    !isset($materiasData['materias']) ||
    !is_array($materiasData['materias'])
) {
    $materiasData['materias'] = [];
}

foreach (
    $materiasData['materias']
    as $materia
) {
    $materiaId =
        (string)(
            $materia['id'] ??
            ''
        );

    $materiaNome =
        trim(
            (string)(
                $materia['nome'] ??
                ''
            )
        );

    if (
        $materiaId !== $id &&
        mb_strtolower(
            $materiaNome,
            'UTF-8'
        ) ===
        mb_strtolower(
            $nome,
            'UTF-8'
        )
    ) {
        http_response_code(409);

        echo json_encode([
            'sucesso' => false,
            'mensagem' => 'Essa matéria já foi cadastrada.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}

$indiceEncontrado = null;
$nomeAnterior = '';

foreach (
    $materiasData['materias']
    as $indice => $materia
) {
    if (
        (string)(
            $materia['id'] ??
            ''
        ) ===
        $id
    ) {
        $indiceEncontrado =
            $indice;

        $nomeAnterior =
            trim(
                (string)(
                    $materia['nome'] ??
                    ''
                )
            );

        break;
    }
}

if ($indiceEncontrado === null) {
    http_response_code(404);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Matéria não encontrada.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$materiaAtual =
    $materiasData['materias']
    [$indiceEncontrado];

$materiaAtual['id'] =
    $id;

$materiaAtual['nome'] =
    $nome;

$materiaAtual['cor'] =
    $cor;

$materiaAtual['icone'] =
    $icone;

$materiasData['materias']
[$indiceEncontrado] =
    $materiaAtual;

foagOrdenarMaterias(
    $materiasData['materias']
);

$salvou =
    foag_est_salvar_texto($codigoUsuario, 'materias', $arquivoMaterias,
        json_encode(
            $materiasData,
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
        'mensagem' => 'Não foi possível atualizar a matéria.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// ==========================================
// SE TROCOU O NOME, ATUALIZA REFERÊNCIAS
// ==========================================

if (
    $nomeAnterior !== '' &&
    $nomeAnterior !== $nome
) {

    // ======================================
    // POMODORO
    // ======================================

    $arquivoPomodoro =
        $pastaUsuario .
        '/pomodoro.json';

    if (file_exists($arquivoPomodoro)) {

        $pomodoro =
            json_decode(
                foag_est_ler_texto($codigoUsuario, 'pomodoro', $arquivoPomodoro),
                true
            );

        if (
            is_array($pomodoro) &&
            isset($pomodoro['sessions']) &&
            is_array($pomodoro['sessions'])
        ) {

            foreach (
                $pomodoro['sessions']
                as &$sessao
            ) {

                foreach (
                    [
                        'discipline',
                        'disciplina',
                        'materia'
                    ]
                    as $campo
                ) {

                    if (
                        isset(
                            $sessao[$campo]
                        ) &&
                        trim(
                            (string)
                            $sessao[$campo]
                        ) ===
                        $nomeAnterior
                    ) {

                        $sessao[$campo] =
                            $nome;

                    }

                }

            }

            unset($sessao);

            foag_est_salvar_texto($codigoUsuario, 'pomodoro', $arquivoPomodoro,
                json_encode(
                    $pomodoro,
                    JSON_PRETTY_PRINT |
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES
                ),
                LOCK_EX
            );

        }

    }

    // ======================================
    // FLASHCARDS
    // ======================================

    $arquivoFlashcards =
        $pastaUsuario .
        '/flashcards.json';

    if (file_exists($arquivoFlashcards)) {

        $flashcards = foag_flash_ler($codigoUsuario,$arquivoFlashcards);

        if (
            is_array($flashcards) &&
            isset($flashcards['baralhos']) &&
            is_array($flashcards['baralhos'])
        ) {

            foreach (
                $flashcards['baralhos']
                as &$baralho
            ) {

                if (
                    isset(
                        $baralho['materia']
                    ) &&
                    trim(
                        (string)
                        $baralho['materia']
                    ) ===
                    $nomeAnterior
                ) {

                    $baralho['materia'] =
                        $nome;

                }

            }

            unset($baralho);

            if (!foag_flash_salvar($codigoUsuario,$arquivoFlashcards,foag_est_json($flashcards))) {
                http_response_code(500);
                echo json_encode([
                    'sucesso' => false,
                    'mensagem' => 'A materia foi atualizada, mas os baralhos nao foram sincronizados. Nao repita a operacao antes de conferir os dados.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

        }

    }

}

echo json_encode([
    'sucesso' => true,
    'mensagem' => 'Matéria atualizada com sucesso.',
    'materia' => $materiaAtual
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);