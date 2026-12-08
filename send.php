<?php

declare(strict_types=1);

const ENQUIRY_RECIPIENT = 'contactleadboosters@gmail.com';
const ENQUIRY_SENDER = 'no-reply@leadboosters.in';
const ENQUIRY_LOG = 'leadboosters-form-log.txt';
const RECEIVED_MESSAGE = 'Thank you. We received your discovery call request and will be in touch.';
const RETRY_MESSAGE = 'We could not receive your enquiry right now. Please try again or call +91 95022 90703.';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, bool $ok, string $message): void
{
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message]);
    exit;
}

function logDirectory(): string
{
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $root = $documentRoot === '' ? false : realpath($documentRoot);
    if ($root === false) {
        throw new RuntimeException('Document root could not be resolved.');
    }

    $configured = getenv('LEADBOOSTERS_LOG_DIR');
    $directory = realpath($configured !== false && $configured !== '' ? $configured : dirname($root));
    if ($directory === false || !is_dir($directory)) {
        throw new RuntimeException('Private log directory does not exist.');
    }

    $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $directoryPrefix = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $compare = PHP_OS_FAMILY === 'Windows' ? 'strncasecmp' : 'strncmp';
    if ($compare($directoryPrefix, $rootPrefix, strlen($rootPrefix)) === 0) {
        throw new RuntimeException('Log directory must be outside the document root.');
    }

    return $directory;
}

function saveEnquiry(string $id, array $fields): bool
{
    $path = logDirectory() . DIRECTORY_SEPARATOR . ENQUIRY_LOG;
    if (is_link($path) || (file_exists($path) && !is_file($path))) {
        throw new RuntimeException('Invalid log file.');
    }

    $previousMask = umask(0077);
    $file = @fopen($path, 'c+b');
    umask($previousMask);
    if ($file === false) {
        throw new RuntimeException('Could not open the enquiry log.');
    }

    try {
        if (!flock($file, LOCK_EX)) {
            throw new RuntimeException('Could not lock the enquiry log.');
        }

        // A retry should not send another email. Check the newest records under the write lock.
        if (fseek($file, 0, SEEK_END) !== 0) {
            throw new RuntimeException('Could not locate the end of the enquiry log.');
        }
        $end = ftell($file);
        if ($end === false) {
            throw new RuntimeException('Could not read the enquiry log size.');
        }
        $start = max(0, $end - 524288);
        if (fseek($file, $start) !== 0) {
            throw new RuntimeException('Could not read recent enquiries.');
        }
        if ($start > 0) {
            fgets($file);
        }
        $recordPrefix = '{"id":"' . $id . '"';
        while (($record = fgets($file)) !== false) {
            if (strncmp($record, $recordPrefix, strlen($recordPrefix)) === 0) {
                return false;
            }
        }

        $record = json_encode(
            ['id' => $id, 'receivedAt' => gmdate('c'), 'answers' => $fields],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";
        if (!feof($file) || fseek($file, $end) !== 0) {
            throw new RuntimeException('Could not reach the end of the enquiry log.');
        }
        if (fwrite($file, $record) !== strlen($record) || !fflush($file)) {
            ftruncate($file, $end);
            throw new RuntimeException('Could not store the full enquiry.');
        }

        return true;
    } finally {
        fclose($file);
    }
}

function emailEnquiry(string $id, array $fields, array $questions): bool
{
    $configuredSender = getenv('LEADBOOSTERS_MAIL_FROM');
    $sender = $configuredSender !== false && $configuredSender !== '' ? $configuredSender : ENQUIRY_SENDER;
    if (!function_exists('mail') || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $escape = static function (string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };
    $rows = '';
    foreach ($fields as $name => $value) {
        $answer = is_array($value) ? implode(', ', $value) : $value;
        $rows .= '<tr><th scope="row" style="padding:8px;text-align:left;background:#edf5fa">'
            . $escape($questions[$name][0]) . '</th><td style="padding:8px">'
            . nl2br($escape($answer)) . "</td></tr>\r\n";
    }

    $body = '<!doctype html><html lang="en"><body>'
        . '<h1>New LeadBoosters discovery call enquiry</h1><p>Reference: ' . $escape($id) . '</p>'
        . '<table border="1" cellspacing="0" style="border-collapse:collapse;border-color:#cbd9e2">'
        . $rows . '</table></body></html>';
    return @mail(ENQUIRY_RECIPIENT, 'New LeadBoosters discovery call enquiry', quoted_printable_encode($body), [
        'From' => 'LeadBoosters <' . $sender . '>',
        'Reply-To' => $fields['workEmail'],
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/html; charset=UTF-8',
        'Content-Transfer-Encoding' => 'quoted-printable',
    ], '-f' . $sender); // Hostinger: bounces and SPF checks use the same domain address as From.
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, false, 'Submit your enquiry using the discovery call form.');
}
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
    respond(403, false, 'Open the LeadBoosters site to submit an enquiry.');
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
    respond(413, false, 'Your enquiry is too long. Please shorten the longer answers and try again.');
}
if (trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]) !== 'application/x-www-form-urlencoded') {
    respond(415, false, 'Submit your enquiry using the discovery call form.');
}
if (($_POST['websiteConfirm'] ?? '') !== '') {
    respond(200, true, RECEIVED_MESSAGE);
}

$id = $_POST['submissionId'] ?? '';
if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $id)) {
    respond(422, false, 'Refresh the page and try submitting your enquiry again.');
}
$id = strtolower($id);

// Each entry has the email label, a byte limit, and optional permitted choices.
$questions = [
    'fullName' => ['Full Name', 200],
    'jobTitle' => ['Your Job Title', 200],
    'workEmail' => ['Professional Email Address', 254],
    'phoneNumber' => ['Contact Number', 80],
    'city' => ['City', 160],
    'companyName' => ['Company Name', 250],
    'websiteUrl' => ['Website URL', 1000],
    'productsOrServices' => ['What Products/Services Do You Offer?', 4000],
    'targetLocations' => ['Which Locations Do You Target?', 500],
    'targetAudience' => ['Could You Describe Your Ideal Target Audience in Detail?', 4000],
    'competitors' => ['Name 3 Competitors', 2000],
    'acquisitionChannels' => ['How Are You Currently Acquiring New Clients for Your Business?', 40, ['Organic', 'Paid ads', 'Referrals', 'Cold outreach', 'Other']],
    'monthlyLeads' => ['How Many Leads Do You Currently Generate Per Month?', 40],
    'salesFunnelOrCrm' => ['Do You Currently Have a Structured Sales Funnel or CRM System?', 1000],
    'acquisitionChallenge' => ['What Is Your Biggest Challenge in Acquiring Clients Right Now?', 4000],
    'conversionChannels' => ['How Do You Convert Leads into Customers?', 40, ['Phone Calls', 'WhatsApp', 'Email', 'In-person meetings', 'Online meetings', 'No defined process']],
    'hasInHouseSalesTeam' => ['Do You Have In-House Sales Team?', 10, ['Yes', 'No']],
    'annualRevenueGoal' => ['What Is Your Annual Revenue Goal?', 200],
    'averageCustomerValue' => ['What Is Your Average Customer Value (₹ Per Deal)?', 40],
    'startTimeline' => ['When Are You Planning to Start Lead Generation Services?', 40, ['Immediately', 'Within 1 month', '1–3 months', 'Just exploring']],
    'monthlyBudget' => ['What Is Your Monthly Budget for Lead Generation & Marketing?', 40, ['₹25K–₹50K', '₹50K–₹1L', '₹1L–₹2L', '2L+']],
    'industrySector' => ['Industry of interest', 40, ['warehouse-racking', 'material-handling', 'warehouse-automation', 'rfid-tracking', 'industrial-automation']],
];
$multipleFields = ['acquisitionChannels', 'conversionChannels'];
$fields = [];
foreach ($questions as $name => $rule) {
    [$label, $maxLength] = $rule;
    $choices = $rule[2] ?? [];
    if ($name === 'industrySector' && !isset($_POST[$name])) {
        continue;
    }
    $answer = $_POST[$name] ?? null;
    if (in_array($name, $multipleFields, true)) {
        if (!is_array($answer) || $answer === [] || count($answer) > count($choices)) {
            respond(422, false, 'Choose at least one listed answer for “' . $label . '”');
        }
        foreach ($answer as $choice) {
            if (!in_array($choice, $choices, true)) {
                respond(422, false, 'Choose a listed answer for “' . $label . '”');
            }
        }
        $fields[$name] = array_values(array_unique($answer));
        continue;
    }
    if (!is_string($answer) || !preg_match('//u', $answer)) {
        respond(422, false, 'Check the answer for “' . $label . '”');
    }
    $answer = trim($answer);
    if ($answer === '' || strlen($answer) > $maxLength || ($choices !== [] && !in_array($answer, $choices, true))) {
        respond(422, false, 'Check the answer for “' . $label . '”');
    }
    $fields[$name] = $answer;
}

if (!filter_var($fields['workEmail'], FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $fields['workEmail'])) {
    respond(422, false, 'Enter a valid professional email address.');
}
if (strlen(preg_replace('/\D/', '', $fields['phoneNumber'])) < 7) {
    respond(422, false, 'Enter a contact number with at least seven digits.');
}
$website = parse_url($fields['websiteUrl']);
if (!in_array(strtolower($website['scheme'] ?? ''), ['http', 'https'], true) || empty($website['host']) || preg_match('/\s/u', $fields['websiteUrl'])) {
    respond(422, false, 'Enter a website URL that starts with https:// or http://.');
}
foreach (['monthlyLeads', 'averageCustomerValue'] as $key) {
    $answer = $fields[$key];
    $number = (float)$answer;
    if (!is_numeric($answer) || !is_finite($number) || $number < 0 || ($key === 'monthlyLeads' && floor($number) !== $number)) {
        respond(422, false, 'Enter a valid number for “' . $questions[$key][0] . '”');
    }
}

try {
    $isNew = saveEnquiry($id, $fields);
} catch (Throwable $error) {
    error_log('LeadBoosters form storage failed: ' . $error->getMessage());
    respond(503, false, RETRY_MESSAGE);
}

if ($isNew) {
    try {
        if (!emailEnquiry($id, $fields, $questions)) {
            error_log('LeadBoosters mail handoff failed for saved enquiry ' . $id);
        }
    } catch (Throwable $error) {
        error_log('LeadBoosters mail handoff failed for saved enquiry ' . $id);
    }
}

respond(200, true, RECEIVED_MESSAGE);
