<?php
// POST: pré-inscrição da LP da Missão Empresarial Manchester 2027.
// O lead sempre vai para o backup (manchester-leads.jsonl). Vai também para o RD CRM
// quando 'manchester' => ['stage_id' => '...'] estiver configurado no rd-crm.php.
require __DIR__ . '/../../footballxp/api/_rd.php';

$in = ltx_read_input();
ltx_rate_limit('mcr');

$pacotes = ['Pacote base · Manchester', 'Base + extensão Londres e Fórmula E', 'Ainda não sei'];
$f = [
    'nome'       => ltx_str($in['nome'] ?? '', 120),
    'empresa'    => ltx_str($in['empresa'] ?? '', 120),
    'cargo'      => ltx_str($in['cargo'] ?? '', 120),
    'whatsapp'   => ltx_digits($in['whatsapp'] ?? ''),
    'email'      => ltx_str($in['email'] ?? '', 160),
    'pacote'     => in_array($in['pacote'] ?? '', $pacotes, true) ? $in['pacote'] : 'Ainda não sei',
    'quantidade' => ltx_digits($in['quantidade'] ?? ''),
    'utm'        => ltx_str($in['utm'] ?? '', 300),
    'pagina'     => ltx_str($in['pagina'] ?? '', 300),
    'consentimento' => !empty($in['consentimento']),
];

if (ltx_str($in['website'] ?? '', 200) !== '') {
    ltx_json(200, ['ok' => true]);
}

$errors = [];
foreach (['nome', 'empresa', 'cargo'] as $k) {
    if ($f[$k] === '') { $errors[] = $k; }
}
if (strlen($f['whatsapp']) < 10 || strlen($f['whatsapp']) > 13) { $errors[] = 'whatsapp'; }
if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) { $errors[] = 'email'; }
if (!$f['consentimento']) { $errors[] = 'consentimento'; }
if ($errors) {
    ltx_json(422, ['ok' => false, 'error' => 'validation', 'fields' => $errors]);
}

ltx_backup('manchester-leads', $f);

$cfg = ltx_config();
$mcr = $cfg['manchester'] ?? [];
$stage = $mcr['stage_id'] ?? '';
if (($cfg['token'] ?? '') === '' || $stage === '') {
    ltx_json(200, ['ok' => true, 'crm' => false]);
}

$deal = ['name' => $f['nome'] . ' — ' . $f['empresa'] . ' (Missão Manchester)', 'deal_stage_id' => $stage];
if (!empty($cfg['user_id'])) { $deal['user_id'] = $cfg['user_id']; }
$contact = [
    'name' => $f['nome'],
    'title' => $f['cargo'],
    'emails' => [['email' => $f['email']]],
    'phones' => [['phone' => $f['whatsapp'], 'type' => 'cellphone']],
    'legal_bases' => [['category' => 'communications', 'type' => 'consent', 'status' => 'granted']],
];
$body = ['deal' => $deal, 'contacts' => [$contact]];
if (!empty($mcr['deal_source_id'])) { $body['deal_source'] = ['_id' => $mcr['deal_source_id']]; }

$r = rd_request('POST', 'deals', [], $body);
$id = rd_deal_id($r['data'] ?? null);
if (!$r['ok'] || $id === '') {
    ltx_backup('manchester-erros', ['status' => $r['status'], 'resp' => $r['data'], 'lead' => $f]);
    ltx_json(200, ['ok' => true, 'crm' => false]);
}

rd_note($id, implode("\n", [
    'Pré-inscrição LP Missão Empresarial Manchester 2027',
    'Nome: ' . $f['nome'],
    'Empresa: ' . $f['empresa'],
    'Cargo: ' . $f['cargo'],
    'WhatsApp: ' . $f['whatsapp'],
    'E-mail: ' . $f['email'],
    'Interesse: ' . $f['pacote'],
    'Pessoas da empresa: ' . ($f['quantidade'] ?: '-'),
    'Origem: ' . ($f['utm'] ?: 'direto'),
    'Consentimento de contato: sim',
]));

ltx_json(200, ['ok' => true, 'crm' => true]);
