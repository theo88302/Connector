<?php
// ============================================================
//  Connector — ALL settings in one place
// ============================================================

// ---- database ----
const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'dribbble';

// ---- time zone (Rwanda). Keep PHP and MySQL on the same clock ----
const APP_TIMEZONE = 'Africa/Kigali';
const MYSQL_OFFSET = '+02:00';

// ---- shown in the footer of every page ----
const DEV_NAME  = 'Theo ProDev';
const DEV_EMAIL = 'niyonsabat01@gmail.com';
const DEV_PHONE = '0790633445';

// ---- presence ----
const ONLINE_SECONDS = 90;      // seen in the last 90 s = "Online"; after that "Active 20 min ago"

// ---- verification / reset codes by EMAIL (Gmail) ----
// 1) Google account -> Security -> turn on 2-Step Verification
// 2) Security -> App passwords -> create one -> paste the 16 letters below (no spaces needed)
const MAIL_USER      = '';                 // e.g. 'niyonsabat01@gmail.com'
const MAIL_PASS      = '';                 // the 16-character App password
const MAIL_FROM_NAME = 'Connector';

// ---- verification / reset codes by SMS ----
// Choose ONE provider: 'africastalking' (good for Rwanda), 'twilio', or '' (SMS off)
const SMS_PROVIDER = '';
// Africa's Talking (https://africastalking.com): create an app, copy username + API key
const AT_USERNAME  = '';                   // 'sandbox' while testing
const AT_API_KEY   = '';
const AT_SANDBOX   = false;                // true while testing with the sandbox
const AT_SENDER    = '';                   // optional approved sender ID
// Twilio (https://twilio.com)
const TWILIO_SID   = '';
const TWILIO_TOKEN = '';
const TWILIO_FROM  = '';                   // your Twilio number, e.g. +12025550123

// If the email/SMS cannot be sent, show the code on the screen (so nobody gets locked out while you are still setting up).
// Set to false when email/SMS work, so codes are ONLY delivered to the phone / email inbox.
const SHOW_CODE_IF_SEND_FAILS = true;

// Open test_delivery.php to test your email/SMS settings. Set to false before going live.
const DEBUG_TOOLS = true;
