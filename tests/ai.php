<?php
if (PHP_SAPI !== 'cli' || $argc !== 2) exit(1);
$private = $argv[1];
require $private . '/core.php';
require $private . '/modules.php';
require $private . '/assist.php';
$db = connect(require PRIVATE_DIR . '/config.php');
$me = row("SELECT id FROM employees WHERE email='calendar0@example.test'");
if (!$me || optionValue('ai_enabled') !== '0') throw new RuntimeException('Use the isolated smoke fixture only.');
setOption('ai_enabled','1');
setOption('ai_key',sealSecret('synthetic-local-test-key','openai'));
setOption('ai_daily_limit','2');
try {
    $reply = aiRequest('Fixture summary','Summarize supplied text','Test discussion',null,function ($body) {
        if ($body['store'] || $body['model'] !== 'gpt-4.1-mini' || $body['input'] !== 'Test discussion') throw new RuntimeException('Malformed API payload.');
        return [200,json_encode(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>'A fixture summary.']]]],
            'usage'=>['input_tokens'=>11,'output_tokens'=>7]])];
    });
    if ($reply !== 'A fixture summary.') throw new RuntimeException('Response decoding failed.');
    $images = visionInput('Read front and back',['data:image/jpeg;base64,YQ==','data:image/png;base64,Yg==']);
    $schema = ['type'=>'object','properties'=>['email'=>['type'=>'string']],'required'=>['email'],'additionalProperties'=>false];
    $failure = aiRequest('Fixture vision','Extract',$images,$schema,function ($body) {
        if ($body['text']['format']['type'] !== 'json_schema' || !$body['text']['format']['strict'] ||
            count($body['input'][0]['content']) !== 3 || $body['input'][0]['content'][1]['type'] !== 'input_image') {
            throw new RuntimeException('Malformed vision request.');
        }
        return [401,json_encode(['error'=>['message'=>'raw-private-fixture-marker','code'=>'invalid_api_key']])];
    },$diagnostic);
    if ($failure !== null || $diagnostic['status'] !== 401 || $diagnostic['result'] !== 'Authentication failed' ||
        str_contains(json_encode($diagnostic),'raw-private-fixture-marker')) throw new RuntimeException('Failure was not safely classified.');
    if (aiFailure(0,'cURL 6 · DNS failure',[])[0] !== 'Transport failure') throw new RuntimeException('Transport classification failed.');
    if (aiFailure(404,'',['error'=>['code'=>'model_not_found']])[0] !== 'Model unavailable') throw new RuntimeException('Model classification failed.');
    if (aiRequest('Fixture cap','Summarize','Test',null,function () { throw new RuntimeException('Quota did not block request.'); }) !== null) throw new RuntimeException('Quota returned output.');
    if ((int)scalar("SELECT COUNT(*) FROM ai_usage WHERE employee_id=? AND outcome='Completed' AND input_tokens=11 AND output_tokens=7",[$me['id']]) !== 1) throw new RuntimeException('Usage was not tracked.');
} finally {
    setOption('ai_enabled','0');
    setOption('ai_key','');
    setOption('ai_daily_limit','10');
}
echo "PASS: mocked Responses API success, failure fallback and daily request cap.\n";
