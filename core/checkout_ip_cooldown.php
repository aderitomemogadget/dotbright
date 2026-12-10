<?php
if (isset($_SERVER['SCRIPT_FILENAME']) && $_SERVER['SCRIPT_FILENAME'] === __FILE__) {
    exit;
}

const DOTBRIGHT_CHECKOUT_COOLDOWN_SECONDS = 5;

function dotbright_checkout_form_attempt()
{
    if (empty($_SESSION['dotbright_checkout_attempt'])) {
        $_SESSION['dotbright_checkout_attempt'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['dotbright_checkout_attempt'];
}

function dotbright_checkout_accept_attempt($attempt, $orderId)
{
    $orders = $_SESSION['dotbright_checkout_orders'] ?? [];
    $orders[$attempt] = (int) $orderId;
    $_SESSION['dotbright_checkout_orders'] = array_slice($orders, -12, null, true);
    unset($_SESSION['dotbright_checkout_attempt']);
}

function dotbright_checkout_client_ip()
{
    $address = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    if (!filter_var($address, FILTER_VALIDATE_IP)) {
        return '';
    }

    $packed = inet_pton($address);
    if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
        $packed = substr($packed, 12);
    }
    return inet_ntop($packed);
}

function dotbright_checkout_query_value($connection, $database, $sql)
{
    $result = new DataObj;
    if (!@$result->db_open($connection, $database, $sql)) {
        throw new RuntimeException('Falha ao consultar o limite do checkout.');
    }
    try {
        if (!is_array($result->db_data) || !array_key_exists('checkout_value', $result->db_data)) {
            throw new RuntimeException('Falta o resultado da consulta do checkout.');
        }
        return $result->db_data['checkout_value'];
    } finally {
        $result->db_close();
    }
}

function dotbright_checkout_insert_order($connection, $database, $ip, $sql)
{
    $lockName = hash('sha256', 'dotbright.checkout.ip:'.$database.':'.$ip);
    $unavailable = array('id' => 0, 'status' => 503, 'retry_after' => 0);
    $locked = false;

    try {
        $lockResult = dotbright_checkout_query_value($connection, $database, "SELECT GET_LOCK('$lockName', 1) AS checkout_value");
        if ($lockResult === null) {
            return $unavailable;
        }
        if ((int) $lockResult === 0) {
            return array('id' => 0, 'status' => 429, 'retry_after' => 2);
        }
        $locked = true;

        // A data UTC e o IP ficam gravados no próprio INSERT da encomenda.
        $cooldownSeconds = DOTBRIGHT_CHECKOUT_COOLDOWN_SECONDS;
        $retryAfter = (int) dotbright_checkout_query_value($connection, $database, "
            SELECT COALESCE(CEIL(TIMESTAMPDIFF(MICROSECOND, UTC_TIMESTAMP(6),
                DATE_ADD(MAX(Data_Submissao_Checkout_UTC), INTERVAL $cooldownSeconds SECOND)) / 1000000), 0) AS checkout_value
            FROM encomendas
            WHERE IP = '$ip'
        ");
        if ($retryAfter > 0) {
            return array('id' => 0, 'status' => 429, 'retry_after' => $retryAfter);
        }

        if (!Runquery($connection, $database, $sql)) {
            return $unavailable;
        }
        $orderId = (int) db_get_last_insert_id($connection);
        return $orderId > 0 ? array('id' => $orderId, 'status' => 0, 'retry_after' => 0) : $unavailable;
    } catch (Throwable $error) {
        error_log('Dotbright: falha ao guardar a encomenda com o limite por IP.');
        return $unavailable;
    } finally {
        if ($locked) {
            try {
                $released = dotbright_checkout_query_value($connection, $database, "SELECT RELEASE_LOCK('$lockName') AS checkout_value");
                if ((int) $released !== 1) {
                    error_log('Dotbright: o bloqueio do checkout já não pertencia à ligação.');
                }
            } catch (Throwable $error) {
                error_log('Dotbright: falha ao libertar o bloqueio do checkout.');
            }
        }
    }
}

function dotbright_checkout_show_error($status, $retryAfter = 0)
{
    if (!headers_sent()) {
        http_response_code($status);
        if ($retryAfter > 0) {
            header('Retry-After: '.$retryAfter);
        }
    }

    if ($status === 429) {
        echo show_alerta2('Aguarde até '.DOTBRIGHT_CHECKOUT_COOLDOWN_SECONDS.' segundos e tente submeter a encomenda novamente.', 'alert');
    } else {
        echo show_alerta2('Neste momento não foi possível registar a encomenda. Tente novamente dentro de instantes.', 'alert');
    }
}
