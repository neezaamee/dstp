<?php
/**
 * 1Link 1Bill / Banking Switch - Bill Inquiry Endpoint
 * 
 * Standard endpoint called by 1Link / Bank of Punjab / Partner Banks
 * when a consumer enters their 12-digit PSID at an ATM, mobile app, or OTC branch.
 */

header('Content-Type: application/json; charset=UTF-8');
define('API_REQUEST', true);
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../../Functions.php';

use App\Models\Voucher;
use App\Models\School;
use App\Models\Student;
use App\Models\Course;
use App\Services\PsidGenerator;

// Allow POST JSON or GET/POST params
$input = [];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    $rawBody = file_get_contents('php://input');
    $json = json_decode($rawBody, true);
    $input = is_array($json) ? $json : $_POST;
} else {
    $input = !empty($_POST) ? $_POST : $_GET;
}

$psidRaw = $input['psid'] ?? $input['consumer_number'] ?? $input['ConsumerNumber'] ?? '';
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

// Strip biller prefix if configured and provided in consumer number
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

// Fetch related student, school, and course
$student = Student::find($voucher->idstudent);
$school = School::find($voucher->idschool);
$course = Course::find($voucher->idcourse);

$dueDate = PsidGenerator::getDueDate($voucher->created_at, 'Y-m-d');
$isExpired = PsidGenerator::isExpired($voucher->created_at);

// 1. Check if expired
if ($isExpired) {
    echo json_encode([
        'response_code' => '02',
        'status' => 'EXPIRED',
        'psid' => $voucher->vouchernumber,
        'student_name' => $student->fullname ?? 'N/A',
        'amount' => (float) $voucher->grand_total,
        'due_date' => $dueDate,
        'message' => 'Voucher / PSID validity has expired.',
    ]);
    exit();
}

// 2. Check if already paid
if ((int) $voucher->status === 1) {
    $payment = feePaymentByVoucherID($voucher->id);
    $admission = findAdmissionByVoucherID($voucher->id);
    echo json_encode([
        'response_code' => '03',
        'status' => 'ALREADY_PAID',
        'psid' => $voucher->vouchernumber,
        'student_name' => $student->fullname ?? 'N/A',
        'amount' => (float) $voucher->grand_total,
        'paid_date' => ($payment && isset($payment->paid_date)) ? $payment->paid_date : 'N/A',
        'registration_no' => $admission->registration ?? 'N/A',
        'message' => 'Voucher has already been paid and processed.',
    ]);
    exit();
}

// 3. Success: Unpaid active voucher found
echo json_encode([
    'response_code' => '00',
    'status' => 'SUCCESS',
    'psid' => $voucher->vouchernumber,
    'formatted_psid' => PsidGenerator::formatForPrint($voucher->vouchernumber),
    'student_name' => $student->fullname ?? 'N/A',
    'father_name' => $student->fathername ?? 'N/A',
    'cnic' => $student->cnic ?? 'N/A',
    'school' => $school->location ?? 'N/A',
    'course' => $course ? ($course->coursename . ' (' . $course->duration . ')') : 'N/A',
    'admission_fee' => (float) $voucher->admission,
    'prospectus_fee' => (float) $voucher->prospectus,
    'pickndrop_fee' => (float) $voucher->pickndrop,
    'discount' => (float) $voucher->discount,
    'amount_payable' => (float) $voucher->grand_total,
    'issue_date' => date('Y-m-d', strtotime($voucher->created_at)),
    'due_date' => $dueDate,
    'message' => 'Bill inquiry successful. Ready for payment.',
]);
