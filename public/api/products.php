<?php
declare(strict_types=1);

/**
 * ITCS333 A5 starter — implement the products CRUD API per README contract.
 * Use db() from src/db.php and PREPARED STATEMENTS for all queries.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function sendJson(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function textLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function validId(?string $value): ?int
{
    if ($value === null || $value === '' || preg_match('/^[1-9][0-9]*$/', $value) !== 1) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return is_int($id) ? $id : null;
}

function validateProduct(array $body, bool $stockDefault = true): array
{
    $fields = [];
    $name = $body['name'] ?? null;
    if (!is_string($name)) {
        $fields['name'] = 'required';
    } else {
        $name = trim($name);
        if ($name === '' || textLength($name) > 100) {
            $fields['name'] = 'required';
        }
    }

    $price = $body['price'] ?? null;
    if (!is_int($price) && !is_float($price)) {
        $fields['price'] = 'number';
    } elseif (!is_finite((float) $price) || (float) $price < 0) {
        $fields['price'] = 'number';
    }

    $stock = $stockDefault ? ($body['stock'] ?? 0) : ($body['stock'] ?? null);
    if ($stockDefault || array_key_exists('stock', $body)) {
        if (!is_int($stock) || $stock < 0) {
            $fields['stock'] = 'integer';
        }
    }

    if ($fields !== []) {
        return [$fields, null];
    }

    $product = [
        'name' => $name,
        'price' => (float) $price,
        'stock' => $stockDefault || array_key_exists('stock', $body) ? (int) $stock : 0,
    ];
    return [[], $product];
}

try {
    if ($method === 'GET') {
        if (array_key_exists('id', $_GET)) {
            $id = validId(is_string($_GET['id']) ? $_GET['id'] : null);
            if ($id === null) {
                sendJson(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row === false) {
                sendJson(404, ['error' => 'not found']);
            }
            sendJson(200, $row);
        }

        $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products ORDER BY id');
        $stmt->execute();
        sendJson(200, $stmt->fetchAll());
    }

    if ($method === 'POST') {
        $body = readJsonBody();
        [$fields, $product] = validateProduct($body);
        if ($fields !== []) {
            sendJson(422, ['error' => 'validation', 'fields' => $fields]);
        }

        $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (?, ?, ?)');
        $stmt->execute([$product['name'], $product['price'], $product['stock']]);
        $id = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
        $stmt->execute([$id]);
        sendJson(201, $stmt->fetch());
    }

    if ($method === 'PUT') {
        $id = validId(is_string($_GET['id'] ?? null) ? $_GET['id'] : null);
        if ($id === null) {
            sendJson(404, ['error' => 'not found']);
        }

        $body = readJsonBody();
        [$fields, $product] = validateProduct($body);
        if ($fields !== []) {
            sendJson(422, ['error' => 'validation', 'fields' => $fields]);
        }

        $stmt = $pdo->prepare('SELECT id FROM products WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->fetch() === false) {
            sendJson(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?');
        $stmt->execute([$product['name'], $product['price'], $product['stock'], $id]);

        $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
        $stmt->execute([$id]);
        sendJson(200, $stmt->fetch());
    }

    if ($method === 'DELETE') {
        $id = validId(is_string($_GET['id'] ?? null) ? $_GET['id'] : null);
        if ($id === null) {
            sendJson(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            sendJson(404, ['error' => 'not found']);
        }
        sendJson(200, ['deleted' => true]);
    }

    sendJson(405, ['error' => 'method not allowed']);
} catch (Throwable $e) {
    sendJson(500, ['error' => 'server error']);
}
