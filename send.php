<?php
/**
 * send.php — Ets GCS contact form handler
 * ---------------------------------------
 * Receives the contact form fields (and an optional file
 * attachment) by POST and sends them to TARGET_EMAIL using PHP's
 * built-in mail() function.
 *
 * IMPORTANT — READ BEFORE UPLOADING:
 *   This file only works on a host that runs PHP (Apache/Nginx +
 *   PHP, e.g. a classic shared-hosting cPanel plan, InfinityFree,
 *   000webhost, Hostinger, etc.). It will NOT work on GitHub Pages,
 *   Netlify, Vercel or Cloudflare Pages — those only serve static
 *   files and cannot run PHP at all.
 *
 *   Also note: PHP's mail() reliability depends entirely on how the
 *   hosting provider has configured its mail server, and most
 *   hosts cap upload size (see upload_max_filesize / post_max_size
 *   in php.ini — often 2–8 MB). Test a few real submissions with
 *   and without an attachment after upload, checking Spam too.
 */

header('Content-Type: application/json; charset=utf-8');

// --- Configuration ---------------------------------------------------
$targetEmail        = "etsgcs@gmail.com";
$maxAttachmentBytes = 8 * 1024 * 1024; // 8 MB
$allowedExtensions  = ['pdf', 'jpg', 'jpeg', 'png', 'heic', 'heif', 'doc', 'docx', 'xls', 'xlsx'];

// --- Only accept POST requests ---------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// --- Read & sanitize text fields --------------------------------------
function field($key) {
    return isset($_POST[$key]) ? trim(strip_tags($_POST[$key])) : '';
}

$name    = field('name');
$email   = field('email');
$phone   = field('phone');
$message = field('message');
$subject = field('subject');

// Honeypot spam trap: real visitors never fill this hidden field.
if (field('website') !== '') {
    echo json_encode(['success' => true]); // pretend success, silently drop
    exit;
}

// --- Validate text fields --------------------------------------------
$errors = [];
if ($name === '')    { $errors[] = 'name'; }
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'email'; }
if ($message === '') { $errors[] = 'message'; }

// --- Validate optional attachment -------------------------------------
$attachment = null;
if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['attachment'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'attachment';
    } elseif ($file['size'] > $maxAttachmentBytes) {
        $errors[] = 'attachment_size';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExtensions, true)) {
            $errors[] = 'attachment_type';
        } elseif (!is_uploaded_file($file['tmp_name'])) {
            $errors[] = 'attachment'; // safety check against tampering
        } else {
            $attachment = $file;
        }
    }
}

if (!empty($errors)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid input', 'fields' => $errors]);
    exit;
}

if ($subject === '') {
    $subject = "Nouvelle demande via le site - $name";
}

// --- Build the e-mail body (plain text part) --------------------------
$bodyText  = "Nom : $name\n";
$bodyText .= "E-mail : $email\n";
$bodyText .= "Téléphone : " . ($phone !== '' ? $phone : '—') . "\n\n";
$bodyText .= "Message :\n$message\n";

$host           = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

if ($attachment) {
    // --- With attachment: build a multipart/mixed MIME message --------
    $boundary = md5(uniqid((string) time(), true));

    $headers  = "From: Site Ets GCS <no-reply@$host>\r\n";
    $headers .= "Reply-To: $name <$email>\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: multipart/mixed; boundary=\"$boundary\"";

    $fileContent = file_get_contents($attachment['tmp_name']);
    $fileEncoded = chunk_split(base64_encode($fileContent));
    $fileName    = basename($attachment['name']);
    $fileType    = $attachment['type'] !== '' ? $attachment['type'] : 'application/octet-stream';

    $emailBody  = "--$boundary\r\n";
    $emailBody .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $emailBody .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $emailBody .= $bodyText . "\r\n\r\n";

    $emailBody .= "--$boundary\r\n";
    $emailBody .= "Content-Type: $fileType; name=\"$fileName\"\r\n";
    $emailBody .= "Content-Transfer-Encoding: base64\r\n";
    $emailBody .= "Content-Disposition: attachment; filename=\"$fileName\"\r\n\r\n";
    $emailBody .= $fileEncoded . "\r\n";
    $emailBody .= "--$boundary--";

    $sent = @mail($targetEmail, $encodedSubject, $emailBody, $headers);
} else {
    // --- No attachment: simple plain-text e-mail -----------------------
    $headers  = "From: Site Ets GCS <no-reply@$host>\r\n";
    $headers .= "Reply-To: $name <$email>\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    $sent = @mail($targetEmail, $encodedSubject, $bodyText, $headers);
}

if ($sent) {
    echo json_encode(['success' => true]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'mail() failed on this server']);
}
