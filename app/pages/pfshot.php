<?php
defined('DD') or exit;
$me = user(); $pdo = db();
$st = $pdo->prepare('SELECT p.shot, i.seller_id, i.created_by FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE p.rowid = ?');
$st->execute([(int)($_GET['id'] ?? 0)]); $r = $st->fetch();
$ok = $r && $r['shot'] !== '' && preg_match('/^[a-f0-9]{20}\.(png|jpg|webp)$/', $r['shot']) && (pf_is_finance($me) || pf_sees_all($me) || (int)$r['seller_id'] === (int)$me['id'] || (int)$r['created_by'] === (int)$me['id']);
$file = $ok ? dirname(__DIR__, 2) . '/data/uploads/pay/' . $r['shot'] : '';
if (!$ok || !is_file($file)) { http_response_code(404); echo 'Not found'; exit; }
while (ob_get_level()) { ob_end_clean(); }
header('Content-Type: ' . ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($file)); header('Cache-Control: private, max-age=3600'); header('X-Content-Type-Options: nosniff');
readfile($file); exit;
