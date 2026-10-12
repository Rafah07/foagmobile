<?php

header('Content-Type: text/plain; charset=utf-8');

$apiKey =
    $_SERVER['OPENAI_API_KEY']
    ?? getenv('OPENAI_API_KEY');

if (
    !$apiKey &&
    function_exists('apache_getenv')
) {
    $apiKey =
        apache_getenv(
            'OPENAI_API_KEY'
        );
}

echo "✓ Chave encontrada pelo PHP.\n";
echo "Testando conexão com a OpenAI...\n\n";

$payload = [
    'model' => 'gpt-6-luna',

    'reasoning' => [
        'effort' => 'none'
    ],

    'input' =>
        'Responda somente com a frase: FOAG conectado com sucesso',

    'max_output_tokens' => 30
];

$ch = curl_init(
    'https://api.openai.com/v1/responses'
);

curl_setopt_array(
    $ch,
    [
        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POST => true,

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ],

        CURLOPT_POSTFIELDS =>
            json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE
            ),

        CURLOPT_TIMEOUT => 30
    ]
);

$response = curl_exec($ch);

if ($response === false) {
    exit(
        "ERRO CURL: "
        . curl_error($ch)
    );
}

$status = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

curl_close($ch);

$data = json_decode(
    $response,
    true
);

if ($status !== 200) {

    echo "ERRO DA API ($status):\n";

    echo $data['error']['message']
        ?? $response;

    exit;
}

$texto = '';

foreach (
    $data['output'] ?? []
    as $item
) {

    if (
        ($item['type'] ?? '') !==
        'message'
    ) {
        continue;
    }

    foreach (
        $item['content'] ?? []
        as $content
    ) {

        if (
            ($content['type'] ?? '') ===
            'output_text'
        ) {

            $texto .=
                $content['text'] ?? '';
        }
    }
}

echo "✓ API funcionando!\n\n";
echo "Resposta:\n";
echo $texto;