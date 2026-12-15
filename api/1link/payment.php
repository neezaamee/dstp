<?php
/**
 * 1Link 1Bill / Banking Switch - Bill Payment Notification Endpoint
 * 
 * Called by 1Link / Bank of Punjab / Partner Banks after successful debit
 * to notify DSTP and mark the voucher paid.
 */

header('Content-Type: application/json; charset=UTF-8');
define('API_REQUEST', true);
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../../Functions.php';

use App\Models\Voucher;
use App\Models\Student;
use App\Services\PsidGenerator;

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'response_code' => '05',
        'status' => 'METHOD_NOT_ALLOWED',
        'message' => 'Only POST requests are allowed for bill payment.'
    ]);
    exit();
}

$rawBody = file_get_contents('php://input');
$json = json_decode($rawBody, true);
$input = is_array($json) ? $json : $_POST;

$psidRaw = $input['psid'] ?? $input['consumer_number'] ?? $input['ConsumerNumber'] ?? '';
$amountPaid = isset($input['amount_paid']) ? (float)$input['amount_paid'] : (isset($input['TransactionAmount']) ? (float)$input['TransactionAmount'] : null);
$tranId = $input['tran_id'] ?? $input['transaction_id'] ?? $input['TranId'] ?? uniqid('1LINK_');
$tranDate = $input['tran_date'] ?? $input['TranDate'] ?? date('Y-m-d H:i:s');
$bankCode = $input['bank_code'] ?? $input['BankCode'] ?? '1LINK';

$psid = PsidGenerator::sanitize($psidRaw);

if (empty($psid)) {
    http_response_code(400);
    echo json_encode([
        'response_code' => '01',
        'status' => 'FAILED',
        'message' => 'Missing or invalid PSID / consumer_number.',
    ]);
    exit();
}

// Strip biller prefix if present
$config = PsidGenerator::getConfig();
$billerPrefix = (string) ($config['biller_prefix'] ?? '');
if (!empty($billerPrefix) && str_starts_with($psid, $billerPrefix)) {
    $psid = substr($psid, strlen($billerPrefix));
}

// Find voucher
$voucher = Voucher::findByNo($psid);

if (!$voucher) {
    http_response_code(404);
    echo json_encode([
        'response_code' => '01',
        'status' => 'NOT_FOUND',
        'psid' => $psidRaw,
        'message' => 'Invalid consumer number or voucher not found.',
    ]);
    exit();
}

// Check if already paid
if ((int) $voucher->status === 1) {
    $payment = feePaymentByVoucherID($voucher->id);
    echo json_encode([
        'response_code' => '03',
        'status' => 'ALREADY_PAID',
        'psid' => $voucher->vouchernumber,
        'payment_id' => $payment->id ?? null,
        'paid_date' => $payment->paid_date ?? null,
        'message' => 'Voucher is already marked as paid.',
    ]);
    exit();
}

// Check expiry if enforced
if (PsidGenerator::isExpired($voucher->created_at)) {
    echo json_encode([
        'response_code' => '02',
        'status' => 'EXPIRED',
        'psid' => $voucher->vouchernumber,
        'due_date' => PsidGenerator::getDueDate($voucher->created_at, 'Y-m-d'),
        'message' => 'Voucher validity has expired. Payment rejected.',
    ]);
    exit();
}

// Check amount if provided
if ($amountPaid !== null && $amountPaid < (float)$voucher->grand_total) {
    http_response_code(400);
    echo json_encode([
        'response_code' => '04',
        'status' => 'INVALID_AMOUNT',
        'psid' => $voucher->vouchernumber,
        'expected_amount' => (float)$voucher->grand_total,
        'received_amount' => $amountPaid,
        'message' => 'Paid amount is less than total payable fee.',
    ]);
    exit();
}

// Process Payment within database transaction
$pdo = getPDO();
$pdo->beginTransaction();
try {
    // 1. Map or default bank ID (1 is default BOP / 1Link partner)
    $bankID = 1;

    // 2. Record fee payment
    $systemUserID = 1; // System Admin / 1Link API user
    $paidDate = date('Y-m-d', strtotime($tranDate));
    $feePaymentID = newFeePayment($voucher->id, $voucher->idstudent, $voucher->idschool, $bankID, $paidDate, $systemUserID);

    if (!$feePaymentID) {
        throw new Exception("Failed to insert fee payment record.");
    }

    // 3. Mark voucher status to paid
    if (!updateVoucherStatusToPaid($voucher->id)) {
        throw new Exception("Failed to update voucher status to paid.");
    }

    // 4. Log audit event
    log_audit_event($systemUserID, 'UPDATE', 'vouchers', $voucher->vouchernumber, "1Link Payment of Rs. {$voucher->grand_total} processed (Ref: {$tranId})");

    $pdo->commit();

    echo json_encode([
        'response_code' => '00',
        'status' => 'SUCCESS',
        'psid' => $voucher->vouchernumber,
        'payment_id' => $feePaymentID,
        'tran_id' => $tranId,
        'amount_paid' => (float) $voucher->grand_total,
        'paid_date' => $paidDate,
        'message' => 'Payment successfully recorded and voucher updated to paid.',
    ]);
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    http_response_code(500);
    echo json_encode([
        'response_code' => '99',
        'status' => 'SYSTEM_ERROR',
        'message' => 'Internal server error processing payment: ' . $e->getMessage(),
    ]);
}
