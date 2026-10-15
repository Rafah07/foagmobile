<?php
/**
 * FOAG - Etapa 4 (perfil)
 * Dados basicos: MySQL e fonte principal de leitura.
 * JSON de perfil/login: espelho temporario para as paginas legadas.
 * Itens da Loja, badges e demais JSON nao sao modificados aqui.
 * NAO colocar senhas de banco neste arquivo. conexao.php fica fora de htdocs.
 */

declare(strict_types=1);

function foagPerfilConectar(): PDO
{
    $arquivo = getenv('FOAG_DB_CONFIG');
    if (!is_string($arquivo) || $arquivo === '') {
        $arquivo = dirname(__DIR__, 3) . '/foag-private/conexao.php';
    }
    if (!is_file($arquivo)) {
        throw new RuntimeException('Configuracao privada do banco nao encontrada.');
    }
    // Executar em escopo isolado: conexao.php declara $senha (do MySQL).
    // Nao pode sobrescrever variaveis do perfil/usuario.
    return (static function (string $caminho): PDO {
        require $caminho;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('Conexao com o banco nao inicializada.');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    })($arquivo);
}

function foagPerfilValidarCodigo(string $codigo): void
{
    if (!preg_match('/^[A-Z0-9]{5}$/D', $codigo)) {
        throw new RuntimeException('Codigo de usuario invalido.');
    }
}

function foagPerfilLerJson(string $arquivo): array
{
    if (!is_file($arquivo)) {
        throw new RuntimeException('Arquivo legado do perfil nao encontrado.');
    }
    $conteudo = @file_get_contents($arquivo);
    if ($conteudo === false) {
        throw new RuntimeException('Falha ao ler arquivo legado do perfil.');
    }
    $dados = json_decode($conteudo, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($dados)) {
        throw new RuntimeException('JSON de perfil invalido.');
    }
    return $dados;
}

/** Retorna campos basicos do MySQL com atributos legados adicionais preservados. */
function foagPerfilCarregar(PDO $pdo, string $codigo, string $arquivoJson): array
{
    foagPerfilValidarCodigo($codigo);
    // A leitura do perfil nao deve exigir a copia JSON.
    // Se a copia existir, preservar atributos extras; nunca confiar nela para
    // sobrescrever os campos basicos que vem do banco.
    $json = [];
    if (is_file($arquivoJson)) {
        try {
            $json = foagPerfilLerJson($arquivoJson);
            if ((string)($json['codigo_usuario'] ?? '') !== $codigo) {
                throw new RuntimeException('Codigo divergente no perfil JSON.');
            }
        } catch (Throwable $erroLegado) {
            // Nao bloquear um perfil valido no MySQL por um espelho velho ou corrompido.
            error_log('[FOAG 2C5A perfil JSON legado ignorado] ' . $erroLegado->getMessage());
            $json = [];
        }
    }
    $sql = 'SELECT u.codigo_usuario, u.nome, u.email,
                   p.nascimento, p.telefone, p.serie, p.escola,
                   p.cidade, p.estado, p.foto, p.termos_aceitos
              FROM usuarios u
              INNER JOIN perfis p ON p.codigo_usuario = u.codigo_usuario
             WHERE u.codigo_usuario = :codigo LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['codigo' => $codigo]);
    $registro = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($registro)) {
        throw new RuntimeException('Perfil nao encontrado no MySQL.');
    }
    // Campos basicos sempre vem do banco; JSON guarda compatibilidade/outros campos.
    return array_merge($json, $registro);
}

/** Grava um arquivo com rename atomico no mesmo diretorio (incl. Windows/XAMPP). */
function foagPerfilGravarAtomico(string $destino, string $conteudo): void
{
    $tmp = $destino . '.foag_' . bin2hex(random_bytes(8)) . '.tmp';
    $fp = @fopen($tmp, 'xb');
    if ($fp === false) {
        throw new RuntimeException('Nao foi possivel criar arquivo temporario do perfil.');
    }
    try {
        $offset = 0;
        $tamanho = strlen($conteudo);
        while ($offset < $tamanho) {
            $n = fwrite($fp, substr($conteudo, $offset));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Falha ao gravar JSON.');
            }
            $offset += $n;
        }
        if (!fflush($fp)) {
            throw new RuntimeException('Falha ao concluir gravacao JSON.');
        }
    } catch (Throwable $e) {
        fclose($fp);
        @unlink($tmp);
        throw $e;
    }
    fclose($fp);
    if (!@rename($tmp, $destino)) {
        @unlink($tmp);
        throw new RuntimeException('Nao foi possivel substituir JSON com seguranca.');
    }
}

function foagPerfilSlug(string $nome): string
{
    $nome = trim(preg_replace('/\s+/u', ' ', $nome) ?? $nome);
    $nome = function_exists('mb_strtolower') ? mb_strtolower($nome, 'UTF-8') : strtolower($nome);
    $nome = strtr($nome, [
        'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a',
        'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
        'ó'=>'o','ò'=>'o','õ'=>'o','ô'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n'
    ]);
    $nome = trim((string) preg_replace('/[^a-z0-9]+/', '_', $nome), '_');
    return $nome === '' ? 'Usuario' : ucfirst($nome);
}

/** Atualiza campos basicos no MySQL. JSON antigos nao bloqueiam alteracoes. */
function foagPerfilSalvar(PDO $pdo, string $codigo, array $usuario,
                          string $arquivoPerfil, string $pastaLogin): void
{
    foagPerfilValidarCodigo($codigo);
    $nome=trim((string)($usuario['nome']??''));
    $nascimento=(string)($usuario['nascimento']??'');
    $telefone=trim((string)($usuario['telefone']??''));
    $serie=trim((string)($usuario['serie']??''));
    $escola=trim((string)($usuario['escola']??''));
    $cidade=trim((string)($usuario['cidade']??''));
    $estado=strtoupper(trim((string)($usuario['estado']??'')));
    $foto=basename((string)($usuario['foto']??'foto_padrao.png'));
    $data=DateTimeImmutable::createFromFormat('!Y-m-d',$nascimento);
    if ($nome==='' || strlen($nome)>200 || !$data || $data->format('Y-m-d')!==$nascimento
        || $data>new DateTimeImmutable('today') || strlen($telefone)>30
        || strlen($serie)>150 || strlen($escola)>255 || strlen($cidade)>150
        || !preg_match('/^[A-Z]{2}$/D',$estado) || strlen($foto)>255) {
        throw new RuntimeException('Os dados do perfil nao passaram na validacao.');
    }
    // Serializa alteracoes na conta; nunca confia em JSON antigo para nomes ou credenciais.
    $pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare('SELECT codigo_usuario FROM usuarios WHERE codigo_usuario=:codigo FOR UPDATE');
        $stmt->execute(['codigo'=>$codigo]);
        if ($stmt->fetchColumn()===false) throw new RuntimeException('Conta nao encontrada no banco.');
        $pdo->prepare('UPDATE usuarios SET nome=:nome WHERE codigo_usuario=:codigo')
            ->execute(['nome'=>$nome,'codigo'=>$codigo]);
        $pdo->prepare('UPDATE perfis SET nascimento=:nasc,telefone=:telefone,serie=:serie,
                      escola=:escola,cidade=:cidade,estado=:estado,foto=:foto WHERE codigo_usuario=:codigo')
            ->execute(['nasc'=>$nascimento,'telefone'=>$telefone?:null,'serie'=>$serie?:null,
                'escola'=>$escola?:null,'cidade'=>$cidade?:null,'estado'=>$estado,'foto'=>$foto,'codigo'=>$codigo]);
        $stmt=$pdo->prepare('SELECT codigo_usuario FROM perfis WHERE codigo_usuario=:codigo');
        $stmt->execute(['codigo'=>$codigo]);
        if ($stmt->fetchColumn()===false) throw new RuntimeException('Perfil nao encontrado no banco.');
        $pdo->commit();
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();throw $e; }
}
