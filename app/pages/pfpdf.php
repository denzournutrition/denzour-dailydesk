<?php
defined('DD') or exit;
$me = user();
$inv = pf_load((int)($_GET['id'] ?? 0));
if (!$inv || !pf_can_use($me) || (!pf_sees_all($me) && (int)$inv['seller_id'] !== (int)$me['id'] && (int)$inv['created_by'] !== (int)$me['id'])) { http_response_code(404); echo 'Not found'; exit; }
$pdf = pf_pdf($inv);
while (ob_get_level()) { ob_end_clean(); }
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $inv['no'] . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf; exit;
