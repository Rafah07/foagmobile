<?php
// Este endpoint antigo atribuía estrelas por minutos informados pelo navegador.
// Foi desativado para impedir créditos sem validação de uma atividade real.
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['sucesso' => false, 'mensagem' => 'Funcao antiga desativada. As estrelas sao processadas pelo sistema de estudos.'], JSON_UNESCAPED_UNICODE);
