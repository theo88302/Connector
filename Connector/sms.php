<?php
// SMS sender. Provider and keys are in config.php (SMS_PROVIDER = 'africastalking' | 'twilio').
// Returns true when the provider accepted the message. The reason for a failure is kept in $GLOBALS['delivery_error'].
function send_sms($to, $text) {
    if (!function_exists('curl_init')) { $GLOBALS['delivery_error'] = 'PHP curl extension is not enabled.'; return false; }
    if (SMS_PROVIDER === 'africastalking') {
        if (AT_USERNAME === '' || AT_API_KEY === '') { $GLOBALS['delivery_error'] = 'Africa\'s Talking is not configured (AT_USERNAME / AT_API_KEY).'; return false; }
        $url = AT_SANDBOX ? 'https://api.sandbox.africastalking.com/version1/messaging' : 'https://api.africastalking.com/version1/messaging';
        $fields = ['username' => AT_USERNAME, 'to' => $to, 'message' => $text];
        if (AT_SENDER !== '') $fields['from'] = AT_SENDER;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'apiKey: ' . AT_API_KEY], CURLOPT_POSTFIELDS => http_build_query($fields)]);
        $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        $j = json_decode((string)$res, true);
        $status = $j['SMSMessageData']['Recipients'][0]['status'] ?? '';
        if ($code === 201 && $status === 'Success') return true;
        $GLOBALS['delivery_error'] = 'Africa\'s Talking: ' . ($err ?: ($status ?: "HTTP $code " . substr((string)$res, 0, 160)));
        return false;
    }
    if (SMS_PROVIDER === 'twilio') {
        if (TWILIO_SID === '' || TWILIO_TOKEN === '' || TWILIO_FROM === '') { $GLOBALS['delivery_error'] = 'Twilio is not configured.'; return false; }
        $ch = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . TWILIO_SID . '/Messages.json');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_USERPWD => TWILIO_SID . ':' . TWILIO_TOKEN,
            CURLOPT_POSTFIELDS => http_build_query(['To' => $to, 'From' => TWILIO_FROM, 'Body' => $text])]);
        $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 201) return true;
        $GLOBALS['delivery_error'] = "Twilio: HTTP $code " . substr((string)$res, 0, 160);
        return false;
    }
    $GLOBALS['delivery_error'] = 'SMS is not configured (SMS_PROVIDER in config.php).';
    return false;
}
