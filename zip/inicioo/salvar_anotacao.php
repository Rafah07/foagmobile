<?php

session_start();

header(
    'Content-Type: application/json; charset=utf-8'
);


// ==========================================
// FUNÇÃO DE RESPOSTA
// ==========================================

function responderAnotacao(
    $dados,
    $status = 200
) {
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


// ==========================================
// LOGIN
// ==========================================

if (
    empty(
        $_SESSION[
            'codigo_usuario'
        ]
    )
) {

    responderAnotacao(
        [
            'sucesso' =>
                false,

            'mensagem' =>
                'Usuário não autenticado.'
        ],
        401
    );
}


// ==========================================
// MÉTODO
// ==========================================

if (
    ($_SERVER['REQUEST_METHOD'] ?? '')
    !== 'POST'
) {

    responderAnotacao(
        [
            'sucesso' =>
                false,

            'mensagem' =>
                'Método não permitido.'
        ],
        405
    );
}


// ==========================================
// RECEBER JSON
// ==========================================

$raw =
    file_get_contents(
        'php://input'
    );


$entrada =
    json_decode(
        $raw,
        true
    );


if (
    !is_array(
        $entrada
    )
) {

    responderAnotacao(
        [
            'sucesso' =>
                false,

            'mensagem' =>
                'Dados inválidos.'
        ],
        400
    );
}


// ==========================================
// TEXTO
// ==========================================

$texto =
    trim(
        (string)(
            $entrada['text'] ??
            ''
        )
    );


if (
    $texto === ''
) {

    responderAnotacao(
        [
            'sucesso' =>
                false,

            'mensagem' =>
                'Digite uma anotação.'
        ],
        400
    );
}


if (
    mb_strlen(
        $texto
    ) > 200
) {

    responderAnotacao(
        [
            'sucesso' =>
                false,

            'mensagem' =>
                'A anotação deve ter no máximo 200 caracteres.'
        ],
        400
    );
}


// ==========================================
// AGENDA / MYSQL (sem JSON obrigatorio)
// ==========================================
$codigoUsuario=(string)$_SESSION['codigo_usuario'];
if (!preg_match('/^[A-Z0-9]{5}$/D',$codigoUsuario)) {
    responderAnotacao(['sucesso'=>false,'mensagem'=>'Conta inválida.'],401);
}
require_once __DIR__ . '/../includes/foag_documentos.php';
$arquivoAgenda = __DIR__ . '/../json/usuarios/' . $codigoUsuario . '/agenda.json';
$id=(int)round(microtime(true)*1000);
$dataCompleta=date('d/m/Y H:i');
$novaNota=['id'=>$id,'titulo'=>'Anotação rápida','texto'=>$texto,'data'=>$dataCompleta];
try {
    foag_doc_atualizar($codigoUsuario,'agenda',$arquivoAgenda,static function(array $agenda) use ($novaNota): array {
        foreach(['notas','tarefas','nao_esquecer'] as $chave) {
            if (!isset($agenda[$chave]) || !is_array($agenda[$chave])) $agenda[$chave]=[];
        }
        array_unshift($agenda['notas'],$novaNota);
        return $agenda;
    });
} catch (Throwable $e) {
    error_log('[FOAG anotacao 2C4] '.$e->getMessage());
    responderAnotacao(['sucesso'=>false,'mensagem'=>'Não foi possível salvar a anotação.'],503);
}
responderAnotacao(['sucesso'=>true,'anotacao'=>[
    'id'=>$id,'titulo'=>'Anotação rápida','text'=>$texto,'date'=>$dataCompleta
]]);
