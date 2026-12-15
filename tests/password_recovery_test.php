<?php
// Run the actual recovery/login functions and input filter against an in-memory
// SQLite adapter. Each HTTP-like request runs separately because login calls exit.
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function recovery_check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}
function load_recovery_functions() {
    $root = dirname(__DIR__);
    $source = file_get_contents($root.'/core/special.php');
    foreach (array('clean_var'=>'referer_dir', 'recuperar_password'=>'show_registo_cliente',
        'show_registo_cliente'=>'save_endereco', 'showFormRecuperarPassword'=>'showFormRegisto') as $name=>$next) {
        $start = strpos($source, 'function '.$name.'(');
        $end = strpos($source, 'function '.$next.'(', $start);
        eval(substr($source, $start, $end-$start));
    }
    $source = file_get_contents($root.'/core/logins.php');
    $start = strpos($source, 'function encripta(');
    $end = strpos($source, 'function desencripta(', $start);
    eval(substr($source, $start, $end-$start));
}

// Test adapters only: no production database, session store or email transport.
function db_opendb_conection($host, $user, $password) { return $GLOBALS['db']; }
class DataObj {
    public $db_data;
    function db_open($db, $name, $sql) {
        $this->db_data = $db->query($sql)->fetch(PDO::FETCH_ASSOC);
        return true;
    }
    function EOF() { return !$this->db_data; }
    function db_close() {}
}
function Runquery($db, $name, $sql) {
    $GLOBALS['db_affected_rows'] = 0;
    $GLOBALS['queries'][] = $sql;
    if (!empty($GLOBALS['failure']) && strpos($sql, 'token_pass=') !== false) {
        return $GLOBALS['failure'] === 'zero_rows';
    }
    $GLOBALS['db_affected_rows'] = $db->exec($sql);
    return true;
}
function cliente_logado() { return false; }
function validEmail($email) { return filter_var($email, FILTER_VALIDATE_EMAIL) !== false; }
function show_clienteForm() { echo 'LOGIN_FORM'; }
function registarTentativaLogin() {}
function limparTentativaLogin() {}
function getLinguas($key, $lang = '') { return $key; }
function seo($url) { return $url; }
function show_alerta($message, $type = '') { return '<p>'.$message.'</p>'; }
function show_alerta2($message) { return show_alerta($message); }
function template_email($template, $body) { return array('subject'=>'Recovery', 'body'=>$body); }
function send_email($email, $subject, $body) {
    $GLOBALS['mail'][] = array('to'=>$email, 'body'=>$body);
    return true;
}

load_recovery_functions();
if (isset($argv[1]) && $argv[1] === '--request') {
    $request = json_decode(stream_get_contents(STDIN), true);
    define('_AUTH_METHOD_', $request['auth']);
    define('_COOKIE_KEY_', 'test-cookie-key');
    define('SITE_HTTP_URL', 'https://store.example.test/');
    $GLOBALS += array('DB_host'=>'', 'DB_user'=>'', 'DB_pass'=>'', 'DB_name'=>'test',
        'site_lang'=>'pt', 'site_http_url'=>SITE_HTTP_URL, 'registo_validar_email'=>1,
        'recuperar_page_id'=>105, 'registo_page_id'=>5, 'template_forgotpass'=>13,
        'key_erro13'=>array('pt'=>'WRONG_PASSWORD'), 'key_erro11'=>array('pt'=>'UNKNOWN_USER'),
        'key_erro14'=>array('pt'=>'INACTIVE'), 'checks'=>0);
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
    $db->exec('CREATE TABLE clientes (ID INTEGER PRIMARY KEY, Username TEXT, Nome TEXT,
        Apelido TEXT, Password TEXT, token_pass TEXT, Ativo INTEGER, Estado INTEGER,
        Token TEXT, failed_attempts INTEGER)');
    foreach ($request['rows'] as $row) {
        $columns = array_keys($row);
        $insert = $db->prepare('INSERT INTO clientes ('.implode(',', $columns).') VALUES ('.
            implode(',', array_fill(0, count($columns), '?')).')');
        $insert->execute(array_values($row));
    }
    $failure = isset($request['failure']) ? $request['failure'] : '';
    $mail = $queries = array();
    $_SESSION = array('ss_cli_ft'=>0, 'ss_site_country'=>'pt');
    $_GET = array('page_id'=>105) + (isset($request['get']) ? $request['get'] : array());
    $_POST = $request['post'];
    $_FILES = $_REQUEST = array();
    $_SERVER['SCRIPT_NAME'] = '/pages.php';
    require dirname(__DIR__).'/core/seguranca.php';
    ob_start();
    register_shutdown_function(function () use ($db) {
        $html = ob_get_clean();
        $rows = $db->query('SELECT * FROM clientes ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            foreach (array('ID','Ativo','Estado','failed_attempts') as $column) $row[$column] = (int)$row[$column];
        }
        echo json_encode(array('html'=>$html, 'rows'=>$rows,
            'session'=>$_SESSION, 'mail'=>$GLOBALS['mail'], 'queries'=>$GLOBALS['queries'],
            'error'=>isset($GLOBALS['error_message']) ? $GLOBALS['error_message'] : ''));
    });
    if ($request['action'] === 'reset') recuperar_password();
    else show_registo_cliente();
    exit;
}

function recovery_request($auth, $rows, $action, $post, $get = array(), $failure = '') {
    $process = proc_open(array(PHP_BINARY, __FILE__, '--request'),
        array(0=>array('pipe','r'), 1=>array('pipe','w'), 2=>array('pipe','w')), $pipes);
    fwrite($pipes[0], json_encode(compact('auth','rows','action','post','get','failure')));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || $errors !== '') throw new RuntimeException('Request failed: '.$errors.$output);
    $result = json_decode($output, true);
    if (!is_array($result)) throw new RuntimeException('Invalid response: '.$output);
    return $result;
}
function recovery_post($password = '') {
    return array('submit1'=>1, 'login'=>0, 'registar'=>0, 'registar_update'=>0,
        'm_email'=>'customer@example.test', 'm_password'=>$password, 'referer'=>'', 'admin'=>0);
}
function recovery_login($auth, $rows, $password) {
    $post = recovery_post($password); $post['login'] = 1;
    return recovery_request($auth, $rows, 'login', $post);
}
function recovery_fixture($hash) {
    return array('ID'=>1, 'Username'=>'customer@example.test', 'Nome'=>'Test', 'Apelido'=>'Customer',
        'Password'=>$hash, 'token_pass'=>'', 'Ativo'=>1, 'Estado'=>1, 'Token'=>'', 'failed_attempts'=>0);
}
function recovery_hash($auth, $password) {
    if ($auth === 'md5') return md5($password);
    if ($auth === 'cookie_key') return md5('test-cookie-key'.$password);
    return base64_encode($password);
}

$checks = 0;
$passwords = array('Example123!', "Quote'and\"Double9", 'Back\\slash9!', '  Space9!  ',
    'OláAção9!', '<b>Exact</b>003C9!', '0', '   ', '<b></b>', '\\');
foreach (array('base64','md5','cookie_key') as $auth) {
    foreach ($passwords as $password) {
        $old = recovery_hash($auth, clean_var($password));
        $rows = array(recovery_fixture($old));
        $login = recovery_login($auth, $rows, $password);
        recovery_check(isset($login['session']['ss_cli_id']) === (clean_var($password) !== ''), $auth.': existing usable registration password works; empty legacy passwords remain blocked');
        recovery_check($login['rows'][0]['Password'] === $old, 'Login does not rewrite existing password');
        $legacy = array(recovery_fixture(recovery_hash($auth, $password)));
        $login = recovery_login($auth, $legacy, $password);
        recovery_check(isset($login['session']['ss_cli_id']), 'Existing exact recovery password works');

        $post = recovery_post(); $post['recupera'] = 1;
        $request = recovery_request($auth, $rows, 'request', $post);
        $token = $request['rows'][0]['token_pass'];
        recovery_check((bool)preg_match('/\A[a-f0-9]{32}\z/', $token), 'Recovery creates a supported token');
        recovery_check($token !== md5($rows[0]['Username']), 'Token is not derived from username');
        recovery_check(count($request['mail']) === 1 && strpos($request['mail'][0]['body']['[token_pass]'], '?token='.$token) !== false, 'Email links to saved token');
        recovery_check($request['rows'][0]['Password'] === $old, 'Request does not change password');
        $login = recovery_login($auth, $request['rows'], $password);
        recovery_check(isset($login['session']['ss_cli_id']) === (clean_var($password) !== ''), 'Existing login behavior is preserved while recovery is pending');

        $view = recovery_request($auth, $request['rows'], 'reset', array(), array('token'=>$token));
        recovery_check(strpos($view['html'], 'name="nova_pass" value="'.$token.'"') !== false, 'Link opens recovery form');
        $new = 'New7!'.$password;
        $resetPost = array('nova_pass'=>$token, 'password_1'=>$new, 'password_2'=>$new);
        $reset = recovery_request($auth, $request['rows'], 'reset', $resetPost);
        recovery_check(strpos($reset['html'], 'key_recuperar_pass_msg') !== false, 'Reset reports success');
        recovery_check($reset['rows'][0]['Password'] === recovery_hash($auth, $new), 'Exact password characters survive filtering and storage');
        recovery_check($reset['rows'][0]['token_pass'] === '', 'Reset consumes token');
        $login = recovery_login($auth, $reset['rows'], $new);
        recovery_check(isset($login['session']['ss_cli_id']) && $login['rows'][0]['failed_attempts'] === 0, 'New password authenticates and clears failures');
        $login = recovery_login($auth, $reset['rows'], $password);
        recovery_check(!isset($login['session']['ss_cli_id']), 'Old password rejected after reset');
        $repeat = recovery_request($auth, $reset['rows'], 'reset', $resetPost);
        recovery_check(strpos($repeat['html'], 'inválida ou já foi utilizada') !== false && $repeat['rows'] === $reset['rows'], 'Token cannot be reused');
    }

    $rows = array(recovery_fixture(recovery_hash($auth, 'Old9!')));
    $rows[0]['token_pass'] = md5($rows[0]['Username']);
    $token = $rows[0]['token_pass'];
    $post = array('nova_pass'=>$token, 'password_1'=>"New'9!", 'password_2'=>"New'9!");
    foreach (array(array('password_2'=>'different'), array('password_1'=>''), array('password_2'=>''),
        array('password_1'=>array('bad')), array('nova_pass'=>''), array('nova_pass'=>array($token)),
        array('nova_pass'=>str_repeat('f',32)), array('nova_pass'=>"' OR 1=1 --")) as $invalid) {
        $result = recovery_request($auth, $rows, 'reset', array_replace($post, $invalid));
        recovery_check($result['rows'] === $rows && strpos($result['html'], 'key_recuperar_pass_msg') === false, 'Invalid reset cannot change account or report success');
    }
    foreach (array('db_error','zero_rows') as $failure) {
        $result = recovery_request($auth, $rows, 'reset', $post, array(), $failure);
        recovery_check($result['rows'] === $rows && strpos($result['html'], 'Não foi possível alterar') !== false, 'Failed update reports error and preserves password/token');
        $requestPost = recovery_post(); $requestPost['recupera'] = 1;
        $result = recovery_request($auth, $rows, 'request', $requestPost, array(), $failure);
        recovery_check(count($result['mail']) === 0 && $result['rows'] === $rows, 'Failed token save sends no email');
    }
    $result = recovery_request($auth, $rows, 'reset', $post);
    recovery_check(strpos($result['html'], 'key_recuperar_pass_msg') !== false, 'Already issued legacy token still works');
    $other = recovery_fixture(recovery_hash($auth, 'Other9!'));
    $other['ID'] = 2; $other['Username'] = 'other@example.test';
    $multiple = array($rows[0], $other);
    $multiple[0]['Username'] = "o'connor@example.test";
    $result = recovery_request($auth, $multiple, 'reset', $post);
    recovery_check($result['rows'][1] === $other && $result['rows'][0]['token_pass'] === '', 'Reset targets only the token owner by ID, including quoted usernames');
    foreach (array('', 'wrong9!', array('bad')) as $wrong) {
        $login = recovery_login($auth, $rows, $wrong);
        recovery_check(!isset($login['session']['ss_cli_id']), 'Empty, wrong or malformed login cannot authenticate');
    }
    $unknown = recovery_post(); $unknown['recupera'] = 1; $unknown['m_email'] = 'unknown@example.test';
    $result = recovery_request($auth, $rows, 'request', $unknown);
    recovery_check($result['rows'] === $rows && count($result['mail']) === 0, 'Unknown account sends no email and changes no account');
    foreach (array(array(), array('token'=>''), array('token'=>array($token)), array('token'=>str_repeat('f',32))) as $get) {
        $result = recovery_request($auth, $rows, 'reset', array(), $get);
        recovery_check(strpos($result['html'], 'inválida ou já foi utilizada') !== false && strpos($result['html'], 'name="recupera_pass"') === false, 'Invalid GET token does not offer a reset form');
    }
    $requestPost = recovery_post(); $requestPost['recupera'] = 1;
    $first = recovery_request($auth, $rows, 'request', $requestPost);
    $second = recovery_request($auth, $first['rows'], 'request', $requestPost);
    recovery_check($first['rows'][0]['token_pass'] !== $second['rows'][0]['token_pass'], 'New request replaces previous token');
    $expiredPost = array_replace($post, array('nova_pass'=>$first['rows'][0]['token_pass']));
    $result = recovery_request($auth, $second['rows'], 'reset', $expiredPost);
    recovery_check($result['rows'] === $second['rows'], 'Replaced link cannot reset password');
    foreach (array('Ativo','Estado') as $field) {
        $inactive = $rows; $inactive[0][$field] = 0;
        $result = recovery_request($auth, $inactive, 'reset', $post);
        $login = recovery_login($auth, $result['rows'], $post['password_1']);
        recovery_check(!isset($login['session']['ss_cli_id']) && $result['rows'][0][$field] === 0, 'Recovery preserves account activation rules');
    }
}
echo 'OK: '.$checks." password recovery/login checks (base64, md5, cookie_key).\n";
