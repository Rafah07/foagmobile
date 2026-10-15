<?php
/** FOAG 6C: tentativas do Quiz, persistidas no MySQL.
 * Não altera estrelas, cadastro, matérias ou flashcards.
 * Não armazena senhas nem a chave da API da IA.
 */
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function quizResposta(int $status, array $dados): void {
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (empty($_SESSION['codigo_usuario'])) {
    quizResposta(401, ['sucesso'=>false, 'mensagem'=>'Faça login novamente.']);
}

// O auxiliar 6A mantém a senha do MySQL isolada das variáveis do formulário.
require_once __DIR__ . '/../../includes/foag_estudos_documentos.php';
try {
    $codigo = foag_est_codigo((string)$_SESSION['codigo_usuario']);
} catch (Throwable $e) {
    quizResposta(401, ['sucesso'=>false, 'mensagem'=>'Sessão inválida.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['acao'] ?? '') !== 'historico') {
        quizResposta(405, ['sucesso'=>false,'mensagem'=>'Operação não permitida.']);
    }
    try {
        $sql = 'SELECT id, materia, dificuldade, formato, origem, total, acertos, status, '
             . 'criado_em, concluido_em FROM foag_quiz_tentativas '
             . 'WHERE codigo_usuario = ? AND status = ? ORDER BY concluido_em DESC, criado_em DESC LIMIT 20';
        $stmt=foag_est_pdo()->prepare($sql);
        $stmt->execute([$codigo,'concluido']);
        quizResposta(200,['sucesso'=>true,'tentativas'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
    } catch (Throwable $e) {
        error_log('FOAG Quiz 6C - historico: '.$e->getMessage());
        quizResposta(500,['sucesso'=>false,'mensagem'=>'Falha ao consultar o histórico do Quiz.']);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    quizResposta(405,['sucesso'=>false,'mensagem'=>'Método não permitido.']);
}

$token = (string)($_SERVER['HTTP_X_FOAG_CSRF'] ?? '');
if (!isset($_SESSION['foag_quiz_csrf']) || !is_string($_SESSION['foag_quiz_csrf'])
    || $token === '' || !hash_equals($_SESSION['foag_quiz_csrf'], $token)) {
    quizResposta(403,['sucesso'=>false,'mensagem'=>'Sessão de segurança expirada. Atualize a página e tente novamente.']);
}

$bruto = file_get_contents('php://input');
if ($bruto === false || strlen($bruto) > 220000) {
    quizResposta(413,['sucesso'=>false,'mensagem'=>'Tentativa excedeu o tamanho permitido.']);
}
try {
    $dados = json_decode($bruto, true, 32, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    quizResposta(400,['sucesso'=>false,'mensagem'=>'Envio inválido.']);
}
if (!is_array($dados)) quizResposta(400,['sucesso'=>false,'mensagem'=>'Dados inválidos.']);

/** Truncagem em caracteres, não em bytes (preserva UTF-8). */
function quizTexto($valor, int $limite): string {
    if (!is_string($valor) && !is_numeric($valor)) return '';
    $texto = trim((string)$valor);
    return function_exists('mb_substr') ? mb_substr($texto, 0, $limite, 'UTF-8') : substr($texto, 0, $limite);
}
function quizJson($valor): string {
    return json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
function quizId($valor): string {
    $id = is_string($valor) ? $valor : '';
    if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
        throw new InvalidArgumentException('Identificador de tentativa inválido.');
    }
    return $id;
}

$acao = $dados['acao'] ?? '';
try {
    $pdo = foag_est_pdo();
    if ($acao === 'iniciar') {
        $config = $dados['configuracao'] ?? [];
        $questoes = $dados['questoes'] ?? null;
        if (!is_array($config) || !is_array($questoes) || !array_is_list($questoes)
            || count($questoes) < 1 || count($questoes) > 20) {
            quizResposta(400,['sucesso'=>false,'mensagem'=>'Configuração ou questões inválidas.']);
        }
        $limpas = [];
        foreach ($questoes as $i=>$questao) {
            if (!is_array($questao) || !isset($questao['options']) || !is_array($questao['options'])
                || !array_is_list($questao['options']) || !in_array(count($questao['options']),[2,4],true)
                || !isset($questao['correctIndex']) || !is_int($questao['correctIndex'])
                || $questao['correctIndex'] < 0 || $questao['correctIndex'] >= count($questao['options'])) {
                quizResposta(400,['sucesso'=>false,'mensagem'=>'Formato de questão inválido na posição '.($i+1).'.']);
            }
            $pergunta = quizTexto($questao['question'] ?? '', 1800);
            if ($pergunta === '') quizResposta(400,['sucesso'=>false,'mensagem'=>'Questão vazia.']);
            $opcoes=[];
            foreach ($questao['options'] as $opcao) {
                $opcoes[]=quizTexto($opcao, 1400);
            }
            if (in_array('', $opcoes, true)) quizResposta(400,['sucesso'=>false,'mensagem'=>'Alternativa vazia.']);
            $limpas[] = [
                'id'=>quizTexto($questao['id'] ?? '',100),
                'type'=>quizTexto($questao['type'] ?? 'multiple',30),
                'question'=>$pergunta,
                'options'=>$opcoes,
                'correctIndex'=>$questao['correctIndex'],
                'correctText'=>quizTexto($questao['correctText'] ?? '',1400),
                'explanation'=>quizTexto($questao['explanation'] ?? '',2400),
                'topic'=>quizTexto($questao['topic'] ?? '',180),
                'difficulty'=>quizTexto($questao['difficulty'] ?? '',20),
                'source'=>quizTexto($questao['source'] ?? '',30),
                'sourceType'=>quizTexto($questao['sourceType'] ?? '',30),
                'sourceTitle'=>quizTexto($questao['sourceTitle'] ?? '',300),
                'sourceUrl'=>quizTexto($questao['sourceUrl'] ?? '',1400),
            ];
        }
        $origem=quizTexto($config['origem'] ?? 'normal',20);
        if (!in_array($origem,['normal','revisao_erros'],true)) $origem='normal';
        $id=bin2hex(random_bytes(16));
        $sql='INSERT INTO foag_quiz_tentativas '
           .'(id, codigo_usuario, materia, dificuldade, formato, origem, questoes_json, total) '
           .'VALUES(?,?,?,?,?,?,?,?)';
        $pdo->prepare($sql)->execute([
            $id, $codigo,
            quizTexto($config['materia'] ?? 'Geral',190),
            quizTexto($config['dificuldade'] ?? 'medium',20),
            quizTexto($config['formato'] ?? 'multiple',20),
            $origem,quizJson($limpas),count($limpas)
        ]);
        quizResposta(201,['sucesso'=>true,'id'=>$id,'total'=>count($limpas)]);
    }

    if ($acao === 'concluir') {
        $id=quizId($dados['id'] ?? '');
        $respostas=$dados['respostas'] ?? null;
        if (!is_array($respostas) || !array_is_list($respostas) || count($respostas) > 20) {
            quizResposta(400,['sucesso'=>false,'mensagem'=>'Respostas inválidas.']);
        }
        $pdo->beginTransaction();
        $busca=$pdo->prepare('SELECT questoes_json,total,status,acertos FROM foag_quiz_tentativas '
                          .'WHERE id=? AND codigo_usuario=? FOR UPDATE');
        $busca->execute([$id,$codigo]);
        $registro=$busca->fetch(PDO::FETCH_ASSOC);
        if (!$registro) {
            $pdo->rollBack();
            quizResposta(404,['sucesso'=>false,'mensagem'=>'Tentativa não encontrada nesta conta.']);
        }
        if ($registro['status'] === 'concluido') {
            $pdo->commit();
            quizResposta(200,['sucesso'=>true,'id'=>$id,'acertos'=>(int)$registro['acertos'],
                             'total'=>(int)$registro['total'],'ja_concluido'=>true]);
        }
        $questoes=json_decode((string)$registro['questoes_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($questoes) || count($questoes)!==count($respostas)) {
            $pdo->rollBack();
            quizResposta(400,['sucesso'=>false,'mensagem'=>'Número de respostas diferente das questões.']);
        }
        $acertos=0;$resultado=[];
        foreach ($respostas as $i=>$indice) {
            if (!is_int($indice) || $indice<0 || $indice>=count($questoes[$i]['options'])) {
                $pdo->rollBack();
                quizResposta(400,['sucesso'=>false,'mensagem'=>'Resposta inválida na questão '.($i+1).'.']);
            }
            $correta=(int)$questoes[$i]['correctIndex'];
            $acertou=($indice===$correta);
            if ($acertou) $acertos++;
            $resultado[]=['questao'=>(int)$i+1,'marcada'=>$indice,'correta'=>$correta,'acertou'=>$acertou];
        }
        $atualiza=$pdo->prepare('UPDATE foag_quiz_tentativas SET respostas_json=?, acertos=?, '
                               .'status=?, concluido_em=NOW() WHERE id=? AND codigo_usuario=?');
        $atualiza->execute([quizJson($resultado),$acertos,'concluido',$id,$codigo]);
        $pdo->commit();
        quizResposta(200,['sucesso'=>true,'id'=>$id,'acertos'=>$acertos,'total'=>count($questoes)]);
    }

    if ($acao === 'diagnostico') {
        $id=quizId($dados['id'] ?? '');
        $diagnostico=$dados['diagnostico'] ?? null;
        if (!is_array($diagnostico)) {
            quizResposta(400,['sucesso'=>false,'mensagem'=>'Diagnóstico inválido.']);
        }
        $salvo=[];
        foreach (['resumo','erros','melhorar','foco'] as $campo) {
            $salvo[$campo]=quizTexto($diagnostico[$campo] ?? '',3000);
        }
        $up=$pdo->prepare('UPDATE foag_quiz_tentativas SET diagnostico_json=? '
                         .'WHERE id=? AND codigo_usuario=? AND status=?');
        $up->execute([quizJson($salvo),$id,$codigo,'concluido']);
        if ($up->rowCount() === 0) {
            // Pode ocorrer se já havia diagnóstico idêntico: verifique a conta/status.
            $ck=$pdo->prepare('SELECT id FROM foag_quiz_tentativas WHERE id=? AND codigo_usuario=? AND status=?');
            $ck->execute([$id,$codigo,'concluido']);
            if (!$ck->fetchColumn()) quizResposta(404,['sucesso'=>false,'mensagem'=>'Tentativa concluída não encontrada.']);
        }
        quizResposta(200,['sucesso'=>true]);
    }
    quizResposta(400,['sucesso'=>false,'mensagem'=>'Ação inválida.']);
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    quizResposta(400,['sucesso'=>false,'mensagem'=>$e->getMessage()]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('FOAG Quiz 6C: '.$e->getMessage());
    quizResposta(500,['sucesso'=>false,'mensagem'=>'Erro ao salvar os dados no MySQL. Confira a tabela e a conexão.']);
}
