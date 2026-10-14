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
    $json = foagPerfilLerJson($arquivoJson);
    if ((string)($json['codigo_usuario'] ?? '') !== $codigo) {
        throw new RuntimeException('Codigo divergente no perfil JSON.');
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

/**
 * Atualiza dados basicos do MySQL e os JSON espelhados.
 * Bloqueia edicoes simultaneas do mesmo perfil, usa transacao e restaura JSON
 * se algum passo falhar. Nao toca em credenciais/hash, estrelas ou itens da Loja.
 */
function foagPerfilSalvar(PDO $pdo, string $codigo, array $usuario,
                          string $arquivoPerfil, string $pastaLogin): void
{
    foagPerfilValidarCodigo($codigo);
    if (!is_dir(dirname($arquivoPerfil)) || !is_dir($pastaLogin)) {
        throw new RuntimeException('Pastas legadas de perfil/login nao encontradas.');
    }

    $nome = trim((string)($usuario['nome'] ?? ''));
    $nascimento = (string)($usuario['nascimento'] ?? '');
    $telefone = trim((string)($usuario['telefone'] ?? ''));
    $serie = trim((string)($usuario['serie'] ?? ''));
    $escola = trim((string)($usuario['escola'] ?? ''));
    $cidade = trim((string)($usuario['cidade'] ?? ''));
    $estado = strtoupper(trim((string)($usuario['estado'] ?? '')));
    $foto = basename((string)($usuario['foto'] ?? 'foto_padrao.png'));
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $nascimento);
    if ($nome === '' || strlen($nome) > 200 || !$data || $data->format('Y-m-d') !== $nascimento
        || $data > new DateTimeImmutable('today') || strlen($telefone) > 30
        || strlen($serie) > 150 || strlen($escola) > 255 || strlen($cidade) > 150
        || !preg_match('/^[A-Z]{2}$/D', $estado) || strlen($foto) > 255) {
        throw new RuntimeException('Os dados do perfil nao passaram na validacao.');
    }

    $mutex = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'foag_perfil_' . $codigo . '.lock';
    $lock = @fopen($mutex, 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('Nao foi possivel bloquear edicoes simultaneas.');
    }
    try {
        $perfilOriginal = @file_get_contents($arquivoPerfil);
        if ($perfilOriginal === false) {
            throw new RuntimeException('Nao foi possivel fazer backup do perfil JSON.');
        }
        $dadosJson = json_decode($perfilOriginal, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($dadosJson) || (string)($dadosJson['codigo_usuario'] ?? '') !== $codigo) {
            throw new RuntimeException('JSON do perfil nao pertence ao usuario.');
        }

        $arquivoLogin = null;
        $loginOriginal = null;
        $dadosLogin = null;
        foreach (glob($pastaLogin . '/*.json') ?: [] as $caminho) {
            $raw = @file_get_contents($caminho);
            if ($raw === false) continue;
            $registro = json_decode($raw, true);
            if (is_array($registro) && (string)($registro['codigo_usuario'] ?? '') === $codigo) {
                $arquivoLogin = $caminho;
                $loginOriginal = $raw;
                $dadosLogin = $registro;
                break;
            }
        }
        if (!is_string($arquivoLogin) || !is_array($dadosLogin)) {
            throw new RuntimeException('Arquivo de login JSON do usuario nao localizado.');
        }

        // Preserva outros campos do JSON: nao sobrescreve progresso, email etc.
        foreach (['nome', 'nascimento', 'telefone', 'serie', 'escola', 'cidade', 'estado', 'foto'] as $campo) {
            $dadosJson[$campo] = $usuario[$campo] ?? null;
        }
        $dadosJson['codigo_usuario'] = $codigo;
        $nomeLoginAnterior = (string)($dadosLogin['nome'] ?? '');
        $dadosLogin['nome'] = $nome; // hashes de senha continuam intactos

        $jsonPerfilNovo = json_encode($dadosJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $jsonLoginNovo = json_encode($dadosLogin, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $novoArquivoLogin = $arquivoLogin;
        if ($nome !== $nomeLoginAnterior) {
            // Apenas para compatibilidade: a busca real e por codigo, nao filename.
            $novoArquivoLogin = $pastaLogin . '/' . foagPerfilSlug($nome) . '.json';
            if ($novoArquivoLogin !== $arquivoLogin && file_exists($novoArquivoLogin)) {
                $novoArquivoLogin = $pastaLogin . '/' . foagPerfilSlug($nome) . '_' . $codigo . '.json';
            }
            if ($novoArquivoLogin !== $arquivoLogin && file_exists($novoArquivoLogin)) {
                throw new RuntimeException('Ja existe um arquivo de login com o novo nome.');
            }
        }

        $perfilEscrito = false;
        $loginEscrito = false;
        $loginRenomeado = false;
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT codigo_usuario FROM usuarios WHERE codigo_usuario = :codigo FOR UPDATE');
            $stmt->execute(['codigo' => $codigo]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('Conta nao existe no MySQL.');
            }
            $stmt = $pdo->prepare('UPDATE usuarios SET nome = :nome WHERE codigo_usuario = :codigo');
            $stmt->execute(['codigo' => $codigo, 'nome' => $nome]);
            $stmt = $pdo->prepare('UPDATE perfis
                  SET nascimento = :nasc, telefone = :telefone, serie = :serie,
                      escola = :escola, cidade = :cidade, estado = :estado, foto = :foto
                WHERE codigo_usuario = :codigo');
            $stmt->execute([
                'nasc' => $nascimento, 'telefone' => $telefone !== '' ? $telefone : null,
                'serie' => $serie !== '' ? $serie : null,
                'escola' => $escola !== '' ? $escola : null,
                'cidade' => $cidade !== '' ? $cidade : null, 'estado' => $estado,
                'foto' => $foto, 'codigo' => $codigo,
            ]);
            $stmt = $pdo->prepare('SELECT codigo_usuario FROM perfis WHERE codigo_usuario = :codigo');
            $stmt->execute(['codigo' => $codigo]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('Perfil nao existe no MySQL.');
            }

            // Os dois JSON continuam disponiveis para paginas ainda nao migradas.
            foagPerfilGravarAtomico($arquivoPerfil, $jsonPerfilNovo);
            $perfilEscrito = true;
            foagPerfilGravarAtomico($arquivoLogin, $jsonLoginNovo);
            $loginEscrito = true;
            if ($novoArquivoLogin !== $arquivoLogin) {
                if (!@rename($arquivoLogin, $novoArquivoLogin)) {
                    throw new RuntimeException('Falha ao renomear JSON de login.');
                }
                $loginRenomeado = true;
            }
            $pdo->commit();
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            try {
                if ($loginRenomeado && is_file($novoArquivoLogin)) {
                    if (!@rename($novoArquivoLogin, $arquivoLogin)) {
                        throw new RuntimeException('Falha ao desfazer nome do JSON de login.');
                    }
                }
                if ($loginEscrito) foagPerfilGravarAtomico($arquivoLogin, $loginOriginal);
                if ($perfilEscrito) foagPerfilGravarAtomico($arquivoPerfil, $perfilOriginal);
            } catch (Throwable $restauracao) {
                error_log('[FOAG perfil restauracao] ' . $restauracao->getMessage());
            }
            throw $erro;
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
