<?php
/** Etapa 2C.1: resumos do Início consultados no MySQL.
 * Para documentos ainda nao importados, permite leitura LEGADA opcional.
 * Nao grava dados, nao modifica a estrutura da Agenda/Estudos e nao publica JSON.
 */
declare(strict_types=1);

function foagInicioDados2C1(PDO $pdo, string $codigo, string $tipo, string $arquivo, array $padrao): array
{
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) {
        throw new InvalidArgumentException('Codigo do usuario invalido.');
    }
    $consultas = [
        'agenda' => ['foag_documentos', true],
        'calendario' => ['foag_documentos', true],
        'materias' => ['foag_estudos_documentos', true],
        'pomodoro' => ['foag_estudos_documentos', true],
        'notas' => ['foag_boletins', false],
    ];
    if (!isset($consultas[$tipo])) throw new InvalidArgumentException('Tipo de resumo invalido.');
    [$tabela, $comTipo] = $consultas[$tipo];
    // A tabela vem somente da lista fixa acima, nunca de dados enviados pelo navegador.
    $sql = 'SELECT conteudo_json FROM ' . $tabela . ' WHERE codigo_usuario = ?'
        . ($comTipo ? ' AND tipo = ?' : '') . ' LIMIT 1';
    $query = $pdo->prepare($sql);
    $params = $comTipo ? [$codigo, $tipo] : [$codigo];
    $query->execute($params);
    $conteudo = $query->fetchColumn();
    if ($conteudo !== false) {
        $dados = json_decode((string)$conteudo, true);
        if (!is_array($dados)) throw new RuntimeException('Resumo invalido no MySQL: ' . $tipo);
        return $dados;
    }
    // Transicao: enquanto a migracao nao estiver 100% completa, somente na
    // ausencia de registro SQL ler a copia antiga, sem gravar de volta no banco.
    if (is_file($arquivo)) {
        $texto = file_get_contents($arquivo);
        if ($texto === false) throw new RuntimeException('Falha na copia antiga: ' . $tipo);
        $dados = json_decode($texto, true);
        if (!is_array($dados)) throw new RuntimeException('JSON legado invalido: ' . $tipo);
        return $dados;
    }
    return $padrao;
}
