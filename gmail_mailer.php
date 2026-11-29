<?php
/**
 * GmailMailer - Standalone Pure PHP SMTP Client for Gmail
 * 
 * Features:
 * - STARTTLS (port 587) and SSL (port 465) support
 * - AUTH LOGIN authentication
 * - Clean MIME HTML email support (UTF-8)
 * - Automatic stripping of spaces from Google 16-character App Passwords
 * - Zero external Composer dependencies
 */
class GmailMailer {
    private $host;
    private $port;
    private $secure;
    private $username;
    private $password;
    private $fromEmail;
    private $fromName;
    private $timeout;
    private $brevoApiKey;
    private $appsScriptUrl;
    private $lastError = "";
    private $logs = [];

    public function __construct(
        $host = "smtp.gmail.com",
        $port = 587,
        $secure = "tls",
        $username = "",
        $password = "",
        $fromEmail = "",
        $fromName = "Library Management System",
        $timeout = 20,
        $brevoApiKey = "",
        $appsScriptUrl = ""
    ) {
        $this->host = !empty($host) ? trim($host) : "smtp.gmail.com";
        $this->port = (int)($port ?: 587);
        $this->secure = strtolower($secure ?: "tls");
        $this->username = trim($username);
        // Clean Google App Password (remove spaces if user pasted "xxxx xxxx xxxx xxxx")
        $this->password = str_replace(" ", "", trim($password));
        $this->fromEmail = !empty($fromEmail) ? trim($fromEmail) : $this->username;
        $this->fromName = !empty($fromName) ? trim($fromName) : "Library Management System";
        $this->timeout = (int)$timeout;
        $this->brevoApiKey = trim((string)$brevoApiKey);
        $this->appsScriptUrl = trim((string)$appsScriptUrl);
    }

    public function getLastError() {
        return $this->lastError;
    }

    public function getLogs() {
        return $this->logs;
    }

    private function log($message) {
        $this->logs[] = "[" . date("H:i:s") . "] " . $message;
    }

    /**
     * Test connection and authentication without sending email
     */
    public function testConnection() {
        if (empty($this->username) || empty($this->password)) {
            $this->lastError = "Gmail address or Google App Password is not configured.";
            return false;
        }

        $socket = $this->connectAndAuth();
        if (!$socket) {
            return false;
        }

        $this->sendCommand($socket, "QUIT");
        fclose($socket);
        return true;
    }

    /**
     * Send an HTML email (via Brevo HTTPS API if configured, otherwise via SMTP)
     */
    public function send($toEmail, $toName, $subject, $htmlBody, $altBody = "") {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            $this->lastError = "Invalid recipient email address: '{$toEmail}'";
            return false;
        }

        if (!empty($this->appsScriptUrl)) {
            return $this->sendViaAppsScript($toEmail, $toName, $subject, $htmlBody, $altBody);
        }

        if (!empty($this->brevoApiKey)) {
            return $this->sendViaBrevoApi($toEmail, $toName, $subject, $htmlBody, $altBody);
        }

        if (empty($this->username) || empty($this->password)) {
            $this->lastError = "Email is not configured. Add APPS_SCRIPT_URL or BREVO_API_KEY (for Render Free), or Gmail SMTP credentials.";
            return false;
        }

        $socket = $this->connectAndAuth();
        if (!$socket) {
            return false;
        }

        // MAIL FROM
        $resp = $this->sendCommand($socket, "MAIL FROM:<" . $this->fromEmail . ">");
        if ($resp["code"] !== 250) {
            $this->lastError = "MAIL FROM rejected: " . $resp["message"];
            $this->sendCommand($socket, "QUIT");
            fclose($socket);
            return false;
        }

        // RCPT TO
        $resp = $this->sendCommand($socket, "RCPT TO:<" . $toEmail . ">");
        if ($resp["code"] !== 250 && $resp["code"] !== 251) {
            $this->lastError = "Recipient rejected ({$toEmail}): " . $resp["message"];
            $this->sendCommand($socket, "QUIT");
            fclose($socket);
            return false;
        }

        // DATA command
        $resp = $this->sendCommand($socket, "DATA");
        if ($resp["code"] !== 354) {
            $this->lastError = "DATA command rejected: " . $resp["message"];
            $this->sendCommand($socket, "QUIT");
            fclose($socket);
            return false;
        }

        // Build Email Headers & Body
        $encodedFromName = "=?UTF-8?B?" . base64_encode($this->fromName) . "?=";
        $encodedToName = !empty($toName) ? "=?UTF-8?B?" . base64_encode($toName) . "?=" : "";
        $encodedSubject = "=?UTF-8?B?" . base64_encode($subject) . "?=";
        $toHeader = $encodedToName ? "{$encodedToName} <{$toEmail}>" : "<{$toEmail}>";
        $messageId = "<" . md5(uniqid(microtime(), true)) . "@" . ($this->host ?: "library.local") . ">";
        $date = date("r");

        $boundary = "----=_Part_" . md5(uniqid(time(), true));

        $headers = [];
        $headers[] = "Date: " . $date;
        $headers[] = "From: {$encodedFromName} <{$this->fromEmail}>";
        $headers[] = "To: {$toHeader}";
        $headers[] = "Subject: {$encodedSubject}";
        $headers[] = "Message-ID: {$messageId}";
        $headers[] = "MIME-Version: 1.0";
        $headers[] = "X-Mailer: LibraryOS Gmail Notification Engine";

        if (empty($altBody)) {
            $altBody = strip_tags(str_replace(["<br>", "<br/>", "<br />", "</p>"], "\r\n", $htmlBody));
        }

        $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundary}\"";

        $body = implode("\r\n", $headers) . "\r\n\r\n";
        
        // Plain text part
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($altBody)) . "\r\n";

        // HTML part
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";

        // End boundary
        $body .= "--{$boundary}--\r\n";

        // End of DATA is marked by "\r\n.\r\n"
        $body .= ".\r\n";

        // Send content
        fwrite($socket, $body);
        $resp = $this->readResponse($socket);

        if ($resp["code"] !== 250) {
            $this->lastError = "Message data failed to send: " . $resp["message"];
            $this->sendCommand($socket, "QUIT");
            fclose($socket);
            return false;
        }

        $this->sendCommand($socket, "QUIT");
        fclose($socket);
        return true;
    }

    /**
     * Execute an HTTPS JSON POST request (cURL with stream fallback)
     */
    private function postJson($url, $payload, $headers = [], $followRedirects = false) {
        $jsonPayload = json_encode($payload);
        $statusCode = 0;
        $responseBody = "";
        $transportError = "";

        if (function_exists("curl_init")) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $followRedirects);
            curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            $responseBody = curl_exec($ch);
            if ($responseBody === false) {
                $transportError = curl_error($ch);
            }
            $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                "http" => [
                    "method" => "POST",
                    "header" => implode("\r\n", $headers),
                    "content" => $jsonPayload,
                    "timeout" => $this->timeout,
                    "follow_location" => $followRedirects ? 1 : 0,
                    "ignore_errors" => true
                ]
            ]);
            $responseBody = @file_get_contents($url, false, $ctx);
            if (isset($http_response_header) && is_array($http_response_header)) {
                foreach ($http_response_header as $hdr) {
                    if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $hdr, $m)) {
                        $statusCode = (int)$m[1];
                    }
                }
            }
            if ($responseBody === false) {
                $transportError = "HTTPS request failed.";
            }
        }

        return [
            "status" => $statusCode,
            "body" => (string)$responseBody,
            "error" => $transportError
        ];
    }

    /**
     * Send email directly from your Gmail via a free Google Apps Script Web App (port 443)
     */
    private function sendViaAppsScript($toEmail, $toName, $subject, $htmlBody, $altBody = "") {
        if (!filter_var($this->appsScriptUrl, FILTER_VALIDATE_URL)) {
            $this->lastError = "Invalid Google Apps Script URL.";
            return false;
        }

        if (empty($altBody)) {
            $altBody = strip_tags(str_replace(["<br>", "<br/>", "<br />", "</p>"], "\r\n", $htmlBody));
        }

        $res = $this->postJson(
            $this->appsScriptUrl,
            [
                "to" => $toEmail,
                "name" => $this->fromName,
                "subject" => $subject,
                "html" => $htmlBody,
                "text" => $altBody
            ],
            ["Content-Type: application/json"],
            true
        );

        if ($res["error"] !== "") {
            $this->lastError = "Apps Script HTTPS connection error: " . $res["error"];
            return false;
        }

        $decoded = json_decode($res["body"], true);
        if ($res["status"] >= 200 && $res["status"] < 300 && (!is_array($decoded) || !empty($decoded["ok"]))) {
            $this->log("Email sent via Google Apps Script (HTTP {$res['status']}).");
            return true;
        }

        $msg = is_array($decoded) ? ($decoded["error"] ?? $res["body"]) : $res["body"];
        $this->lastError = "Apps Script Error (HTTP {$res['status']}): " . (trim((string)$msg) ?: "Unknown error");
        return false;
    }

    /**
     * Send email over HTTPS (port 443) using Brevo Transactional Email API
     */
    private function sendViaBrevoApi($toEmail, $toName, $subject, $htmlBody, $altBody = "") {
        $senderEmail = $this->fromEmail ?: $this->username;
        if (!filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
            $this->lastError = "Sender email is required for Brevo API (set SMTP_USERNAME or Sender Email).";
            return false;
        }

        if (empty($altBody)) {
            $altBody = strip_tags(str_replace(["<br>", "<br/>", "<br />", "</p>"], "\r\n", $htmlBody));
        }

        $res = $this->postJson(
            "https://api.brevo.com/v3/smtp/email",
            [
                "sender" => [
                    "name" => $this->fromName,
                    "email" => $senderEmail
                ],
                "to" => [[
                    "email" => $toEmail,
                    "name" => !empty($toName) ? $toName : $toEmail
                ]],
                "subject" => $subject,
                "htmlContent" => $htmlBody,
                "textContent" => $altBody
            ],
            [
                "accept: application/json",
                "api-key: " . $this->brevoApiKey,
                "content-type: application/json"
            ],
            false
        );

        if ($res["error"] !== "") {
            $this->lastError = "Brevo HTTPS connection error: " . $res["error"];
            return false;
        }

        if ($res["status"] >= 200 && $res["status"] < 300) {
            $this->log("Email accepted by Brevo HTTPS API (HTTP {$res['status']}).");
            return true;
        }

        $decoded = json_decode($res["body"], true);
        $apiMsg = $decoded["message"] ?? trim($res["body"]);
        $this->lastError = "Brevo API Error (HTTP {$res['status']}): " . ($apiMsg ?: "Unknown error");
        return false;
    }

    /**
     * Helper to establish socket connection and complete TLS + AUTH
     */
    private function connectAndAuth() {
        $context = stream_context_create([
            "socket" => [
                "bindto" => "0:0"
            ],
            "ssl" => [
                "verify_peer" => false,
                "verify_peer_name" => false,
                "allow_self_signed" => true,
            ]
        ]);

        $prefix = ($this->secure === "ssl") ? "ssl://" : "tcp://";
        $target = $prefix . $this->host . ":" . $this->port;

        $this->log("Connecting to {$target}...");
        $socket = @stream_socket_client($target, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);

        if (!$socket) {
            $this->lastError = "Could not connect to Gmail SMTP server ({$target}): {$errstr} [Code {$errno}]";
            $this->log($this->lastError);
            return false;
        }

        stream_set_timeout($socket, $this->timeout);

        // Read initial 220 banner
        $resp = $this->readResponse($socket);
        if ($resp["code"] !== 220) {
            $this->lastError = "Invalid server greeting: " . $resp["message"];
            fclose($socket);
            return false;
        }

        // Send EHLO
        $ehloHost = gethostname() ?: "localhost";
        $resp = $this->sendCommand($socket, "EHLO " . $ehloHost);
        if ($resp["code"] !== 250) {
            $this->lastError = "EHLO failed: " . $resp["message"];
            fclose($socket);
            return false;
        }

        // If TLS, negotiate STARTTLS
        if ($this->secure === "tls") {
            $resp = $this->sendCommand($socket, "STARTTLS");
            if ($resp["code"] !== 220) {
                $this->lastError = "STARTTLS rejected by server: " . $resp["message"];
                fclose($socket);
                return false;
            }

            // Enable TLS encryption
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }

            $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
            if (!$cryptoOk) {
                $this->lastError = "Failed to establish TLS encryption handshake with {$this->host}.";
                fclose($socket);
                return false;
            }

            // Resend EHLO over encrypted TLS stream
            $resp = $this->sendCommand($socket, "EHLO " . $ehloHost);
            if ($resp["code"] !== 250) {
                $this->lastError = "EHLO after TLS failed: " . $resp["message"];
                fclose($socket);
                return false;
            }
        }

        // AUTH LOGIN
        $resp = $this->sendCommand($socket, "AUTH LOGIN");
        if ($resp["code"] !== 334) {
            $this->lastError = "AUTH LOGIN rejected: " . $resp["message"];
            fclose($socket);
            return false;
        }

        // Send Username
        $resp = $this->sendCommand($socket, base64_encode($this->username));
        if ($resp["code"] !== 334) {
            $this->lastError = "Username rejected: " . $resp["message"];
            fclose($socket);
            return false;
        }

        // Send Password
        $resp = $this->sendCommand($socket, base64_encode($this->password));
        if ($resp["code"] !== 235) {
            $this->lastError = "Gmail Authentication Failed (535): Incorrect Gmail address or Google App Password. " .
                               "Note: You must use a 16-character 'App Password' generated from your Google Account (Security -> 2-Step Verification -> App passwords).";
            fclose($socket);
            return false;
        }

        $this->log("Authenticated successfully with Gmail SMTP.");
        return $socket;
    }

    private function sendCommand($socket, $command) {
        $this->log("> " . (strpos($command, "AUTH") === false && strlen($command) < 80 ? $command : "[ENCRYPTED/AUTH DATA]"));
        fwrite($socket, $command . "\r\n");
        return $this->readResponse($socket);
    }

    private function readResponse($socket) {
        $response = "";
        $code = 0;

        while (!feof($socket)) {
            $line = fgets($socket, 1024);
            if ($line === false) {
                break;
            }
            $response .= $line;
            $this->log("< " . trim($line));

            // Check if this is the final line of multi-line response (e.g. "250 OK" vs "250-SIZE")
            if (preg_match('/^(\d{3})(?: (.*))?$/', $line, $matches)) {
                $code = (int)$matches[1];
                break;
            }
        }

        return [
            "code" => $code,
            "message" => trim($response)
        ];
    }
}
