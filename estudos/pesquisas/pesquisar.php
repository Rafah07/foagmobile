<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, array $body): never {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (empty($_SESSION['codigo_usuario'])) reply(401,['sucesso'=>false,'mensagem'=>'Faça login para usar as pesquisas.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405,['sucesso'=>false,'mensagem'=>'Use o método POST.']);
$raw = file_get_contents('php://input');
if (!is_string($raw) || strlen($raw)>10000) reply(413,['sucesso'=>false,'mensagem'=>'Dados da pesquisa muito longos.']);
$req = json_decode($raw,true);
if (!is_array($req) || empty($_SESSION['foag_research_csrf']) || !hash_equals((string)$_SESSION['foag_research_csrf'],(string)($req['csrf']??''))) reply(403,['sucesso'=>false,'mensagem'=>'Sessão expirada. Atualize a página.']);
$topic = trim((string)($req['topic']??''));
$focus = trim((string)($req['focus']??''));
$language = (string)($req['language']??'pt');
$limit = (int)($req['limit']??10);
$sources = $req['sources']??[];
$allowedTypes = ['sites','academic','books','videos'];
if (!is_array($sources)) reply(422,['sucesso'=>false,'mensagem'=>'Selecione os tipos de materiais.']);
$sources = array_values(array_unique(array_filter($sources,static fn($v)=>is_string($v)&&in_array($v,$allowedTypes,true))));
if (mb_strlen($topic)<3 || mb_strlen($topic)>180 || mb_strlen($focus)>800) reply(422,['sucesso'=>false,'mensagem'=>'Informe um tema válido (3 a 180 caracteres).']);
if (!$sources || count($sources)>4) reply(422,['sucesso'=>false,'mensagem'=>'Escolha pelo menos um tipo de fonte.']);
if (!in_array($language,['pt','both','en'],true) || !in_array($limit,[6,10,15],true)) reply(422,['sucesso'=>false,'mensagem'=>'Configuração da pesquisa inválida.']);
if (time()-(int)($_SESSION['foag_research_last']??0)<12) reply(429,['sucesso'=>false,'mensagem'=>'Aguarde alguns segundos antes de pesquisar novamente.']);

$key = $_SERVER['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ?: '';
if (!$key && function_exists('apache_getenv')) $key=apache_getenv('OPENAI_API_KEY');
$key=is_string($key)?trim($key):'';
if ($key==='') reply(503,['sucesso'=>false,'mensagem'=>'A chave OPENAI_API_KEY não está configurada no servidor.']);
if (!function_exists('curl_init')) reply(503,['sucesso'=>false,'mensagem'=>'A extensão PHP cURL precisa estar habilitada.']);

function callOpenAI(array $payload,string $key): array {
    $body=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    if ($body===false) reply(422,['sucesso'=>false,'mensagem'=>'Não foi possível preparar a pesquisa.']);
    $ch=curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($ch,[
      CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
      CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],
      CURLOPT_CONNECTTIMEOUT=>12,CURLOPT_TIMEOUT=>105
    ]);
    $result=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);curl_close($ch);
    if (!is_string($result)) reply(502,['sucesso'=>false,'mensagem'=>'Sem resposta da IA. Verifique a conexão do servidor. '.($error?:'')]);
    $decoded=json_decode($result,true);
    if ($status<200 || $status>=300) {
      $errorMessage=match($status){401=>'A chave de API foi recusada.',429=>'O limite de consultas da IA foi atingido. Tente novamente em instantes.',400=>'A pesquisa web não pôde ser iniciada. Confira o modelo e a ferramenta web_search da API.',default=>'O serviço de pesquisa está indisponível no momento.'};
      reply(($status===429)?429:502,['sucesso'=>false,'mensagem'=>$errorMessage]);
    }
    if (!is_array($decoded)) reply(502,['sucesso'=>false,'mensagem'=>'A IA retornou dados inválidos.']);
    return $decoded;
}
function outputText(array $response): string {
    $text='';
    foreach (($response['output']??[]) as $item) {
      if (($item['type']??'')!=='message') continue;
      foreach (($item['content']??[]) as $block) if (($block['type']??'')==='output_text') $text.=(string)($block['text']??'');
    }
    return $text;
}
function validLink($input): ?string {
    if (!is_string($input) || strlen($input)>2000) return null;
    $url=trim($input);
    if (!filter_var($url,FILTER_VALIDATE_URL)) return null;
    $parts=parse_url($url);
    if (!is_array($parts) || !in_array(strtolower($parts['scheme']??''),['http','https'],true))return null;
    if (isset($parts['user']) || isset($parts['pass'])) return null;
    $host=strtolower((string)($parts['host']??''));
    if (!preg_match('/^(?=.{4,253}$)[a-z0-9-]+(?:\.[a-z0-9-]+)+$/',$host)) return null;
    if (str_ends_with($host,'.local') || str_ends_with($host,'.internal') || $host==='localhost')return null;
    $blocked=['reddit.com','quora.com','tiktok.com','facebook.com','instagram.com','x.com','pinterest.com','chatgpt.com'];
    foreach ($blocked as $domain) if ($host===$domain || str_ends_with($host,'.'.$domain)) return null;
    return $url;
}
function collectSources(array $response): array {
    $found=[];
    $add=static function($url,$title) use (&$found): void {
      $url=validLink($url);
      if ($url===null) return;
      $host=strtolower(parse_url($url,PHP_URL_HOST)?:'');
      $key= strtolower(preg_replace('/#.*$/','',rtrim($url,'/')));
      if (isset($found[$key]))return;
      $title=trim(is_string($title)?$title:'');
      $found[$key]=['url'=>$url,'title'=>mb_substr($title!==''?$title:$host,0,200),'domain'=>$host];
    };
    foreach(($response['output']??[])as $item){
      if (($item['type']??'')==='web_search_call') {
        foreach (($item['action']['sources']??[]) as $source) if(is_array($source))$add($source['url']??null,$source['title']??'');
      }
      if (($item['type']??'')==='message') {
        foreach (($item['content']??[]) as $block) {
          foreach(($block['annotations']??[]) as $annotation) if (is_array($annotation) && ($annotation['type']??'')==='url_citation')$add($annotation['url']??null,$annotation['title']??'');
        }
      }
    }
    return array_slice(array_values($found),0,65);
}
function fallbackCategory(string $domain): string {
    if (preg_match('/(^|\.)(youtube\.com|youtu\.be|vimeo\.com|ted\.com)$/',$domain))return 'videos';
    if (preg_match('/(^|\.)(books\.google\.[a-z.]+|openlibrary\.org|gutenberg\.org|archive\.org|worldcat\.org|goodreads\.com)$/',$domain))return 'books';
    if (preg_match('/(^|\.)(scielo\.[a-z.]+|pubmed\.ncbi\.nlm\.nih\.gov|arxiv\.org|doi\.org|nature\.com|springer\.com|sciencedirect\.com|periodicos\.capes\.gov\.br|researchgate\.net|scholar\.google\.[a-z.]+)$/',$domain))return 'academic';
    return 'sites';
}

$typeNames=['sites'=>'sites de instituições, órgãos oficiais ou portais didáticos','academic'=>'artigos, trabalhos acadêmicos, universidades, periódicos e repositórios científicos','books'=>'livros, bibliotecas digitais, editoras ou páginas de livros','videos'=>'videoaulas e palestras educativas com URLs diretas de vídeo'];
$langText=['pt'=>'somente recursos em português do Brasil ou português','both'=>'materiais em português e em inglês (diversifique quando houver)','en'=>'somente recursos em inglês'][$language];
$queries=[];
foreach ($sources as $source) $queries[]='Busque '.$typeNames[$source].' relacionados especificamente a "'.$topic.'"';
// Uma chamada usa pesquisa web real; a segunda organiza somente URLs efetivamente encontradas.
$researchPrompt="Tema de estudo do aluno: {$topic}\nRecorte de interesse: {$focus}\nIdioma: {$langText}\n".implode("\n",$queries).
"\nFaça buscas web reais adequadas a CADA categoria selecionada. Para vídeos, busque páginas de videoaulas reais (preferência por URLs de vídeo). Para livros, procure páginas de livro em catálogos ou bibliotecas, mesmo que não tenham leitura gratuita. Para artigos, busque páginas de artigos específicos. Para sites, portais confiáveis. Priorize fontes educacionais e conteúdo diretamente relevante. Não invente links; cite somente páginas obtidas em busca. Não precisa gerar uma lista final longa.";
$web=callOpenAI([
 'model'=>'gpt-6-luna','store'=>false,'reasoning'=>['effort'=>'low'],
 'tools'=>[['type'=>'web_search','search_context_size'=>'medium','external_web_access'=>true,
   'filters'=>['blocked_domains'=>['reddit.com','quora.com','tiktok.com','facebook.com','instagram.com','x.com']]]],
 'tool_choice'=>'required','include'=>['web_search_call.action.sources'],
 'instructions'=>'Você é o pesquisador educacional do FOAG. Realize a busca web solicitada e priorize páginas reais de fontes confiáveis. Não fabrique URLs ou títulos.',
 'input'=>$researchPrompt,'max_output_tokens'=>1100
],$key);
$candidates=collectSources($web);
if (!$candidates) reply(502,['sucesso'=>false,'mensagem'=>'A pesquisa não retornou links utilizáveis. Tente novamente com outro tema.']);
$candidateDict=[];
foreach ($candidates as $i=>$source) $candidateDict['F'.($i+1)]=$source;
$sourceList=[];foreach ($candidateDict as $id=>$source)$sourceList[]=['id'=>$id,'title'=>$source['title'],'url'=>$source['url']];
$schema=[
  'type'=>'object','properties'=>[
     'description'=>['type'=>'string'],
     'recommendations'=>['type'=>'array','items'=>['type'=>'object','properties'=>[
       'id'=>['type'=>'string'],
       'category'=>['type'=>'string','enum'=>['sites','academic','books','videos']],
       'language'=>['type'=>'string','enum'=>['pt','en','unknown']],
       'summary'=>['type'=>'string'],
       'why'=>['type'=>'string']
     ],'required'=>['id','category','language','summary','why'],'additionalProperties'=>false]]
  ],'required'=>['description','recommendations'],'additionalProperties'=>false
];
$selection=callOpenAI([
 'model'=>'gpt-6-luna','store'=>false,'reasoning'=>['effort'=>'none'],
 'instructions'=>'Você recomenda fontes para estudantes. Você recebe URLs reais identificadas por IDs, obtidas anteriormente de busca web. SELECIONE SOMENTE IDs existentes da lista. Nunca invente links, títulos, conteúdo, datas, autores ou afirmações específicas que não sejam sustentadas pelo título/URL. Utilize as categorias e idiomas solicitados; ignore fontes que não se encaixam ou que não permitem inferir idioma com confiança. Um link de artigo específico é preferível à homepage do repositório. Para vídeo, selecione páginas de vídeo ou aula (não home do YouTube). Para livro, selecione catálogo/livro. Se faltar fonte para uma categoria, não force. Na dúvida, use summary breve e prudente. Descreva por que ajuda a estudar o tema. Não trate inferência de idioma como verificação conclusiva.',
 'input'=>"TEMA: {$topic}\nRECORTE: {$focus}\nCATEGORIAS PERMITIDAS: ".implode(', ',$sources)."\nIDIOMAS: {$langText}\nLIMITE DE RECOMENDAÇÕES: {$limit}\nREFERÊNCIAS ENCONTRADAS PELO BUSCADOR (IDs permitidos):\n".json_encode($sourceList,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).
 "\nEscolha fontes variadas e relevantes, não repita URLs. Se não houver o suficiente, retorne menos resultados. Os textos de descrição não devem fingir que você leu a obra inteira.",
 'text'=>['format'=>['type'=>'json_schema','name'=>'fontes_foag','strict'=>true,'schema'=>$schema]],'max_output_tokens'=>2800
],$key);
$organized=json_decode(outputText($selection),true);
if (!is_array($organized) || !is_array($organized['recommendations']??null)) reply(502,['sucesso'=>false,'mensagem'=>'A IA encontrou links, mas não conseguiu organizar os materiais. Tente novamente.']);
$results=[];$used=[];
foreach($organized['recommendations'] as $choice){
  if (!is_array($choice))continue;
  $id=(string)($choice['id']??'');$cat=(string)($choice['category']??'');$lang=(string)($choice['language']??'');
  if(!isset($candidateDict[$id])||isset($used[$id])||!in_array($cat,$sources,true)||!in_array($lang,['pt','en'],true))continue;
  if ($language==='pt' && $lang!=='pt')continue;
  if ($language==='en' && $lang!=='en')continue;
  $src=$candidateDict[$id];$baseCategory=fallbackCategory($src['domain']);
  // Não confundir automaticamente domínios especializados com outras categorias.
  if ($baseCategory!=='sites' && $baseCategory!==$cat)continue;
  $used[$id]=true;
  $results[]=[
    'title'=>$src['title'],'url'=>$src['url'],'domain'=>$src['domain'],
    'category'=>$cat,'language'=>$lang,
    'summary'=>mb_substr(trim((string)($choice['summary']??'')),0,260),
    'why'=>mb_substr(trim((string)($choice['why']??'')),0,180)
  ];
  if (count($results)>=$limit)break;
}
$foundTypes=array_column($results,'category');
$missing=array_values(array_diff($sources,$foundTypes));
$description=mb_substr(trim((string)($organized['description']??'')),0,240);
if($description==='') $description='Seleção de materiais encontrados na web para aprofundar o estudo.';
$user=(string)$_SESSION['codigo_usuario'];
if (preg_match('/^[a-zA-Z0-9_-]{1,100}$/',$user)) {
  $dir=__DIR__.'/../../json/usuarios/'.$user;
  if (is_dir($dir)) {
    $path=$dir.'/pesquisas.json';
    $fp=@fopen($path,'c+');
    if($fp && flock($fp,LOCK_EX)){
      $contents=stream_get_contents($fp);
      $store=json_decode($contents?:'{}',true);
      $history=is_array($store['pesquisas']??null)?$store['pesquisas']:[];
      $history[]=['id'=>bin2hex(random_bytes(12)),'topic'=>$topic,'focus'=>$focus,'sources'=>$sources,'language'=>$language,'created_at'=>gmdate('c'),'description'=>$description,'results'=>$results,'missing'=>$missing];
      $history=array_slice($history,-20);
      $json=json_encode(['pesquisas'=>$history],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_INVALID_UTF8_SUBSTITUTE);
      if(is_string($json)){rewind($fp);ftruncate($fp,0);fwrite($fp,$json);fflush($fp);}
      flock($fp,LOCK_UN);fclose($fp);
    } elseif($fp)fclose($fp);
  }
}
$_SESSION['foag_research_last']=time();
reply(200,['sucesso'=>true,'topic'=>$topic,'description'=>$description,'results'=>$results,'missing'=>$missing]);
