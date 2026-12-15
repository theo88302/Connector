<?php
// LibreTranslate client.
// Install & run once:   pip install libretranslate   then   libretranslate --host 127.0.0.1 --port 5000
// (Add  --load-only en,fr,rw  to load only the languages you need.)
const LT_URL = 'http://localhost:5000/translate';

// Translates $text into $target (en | rw | fr). If the service is offline or the language model is
// missing, the original text is returned and $GLOBALS['translate_failed'] is set to true.
function translate_text($text, $target, $source = 'auto') {
    $text = trim($text);
    if ($text === '' || !in_array($target, ['en', 'fr', 'rw'], true)) return $text;
    $ch = curl_init(LT_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['q' => $text, 'source' => $source, 'target' => $target, 'format' => 'text']),
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false || $code !== 200) { $GLOBALS['translate_failed'] = true; return $text; }
    $j = json_decode($res, true);
    if (empty($j['translatedText'])) { $GLOBALS['translate_failed'] = true; return $text; }
    return $j['translatedText'];
}
