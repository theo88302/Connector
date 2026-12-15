# Connector (dribbble) v2 — setup

PHP 8 + MySQL/MariaDB. Tested with PHP 8.3 and MariaDB 10.11.

## 1. Install (XAMPP)
1. Copy this folder to `C:\xampp\htdocs\dribbble`.
2. Start **Apache** and **MySQL** in XAMPP.
3. phpMyAdmin -> *Import* -> `sql/dribbble.sql`  (**recreates the tables: old data is deleted**).
4. If your MySQL has a password, edit the `new mysqli(...)` line in `dbconnection.php`.
5. Open http://localhost/dribbble/
6. **Your logo:** copy your logo to `assets/logo.png` (replace the placeholder). It is used on every page and as the browser tab icon.

## 1b. Settings: `config.php`
All settings are in one file: database, time zone, the contact details shown in every footer, email, SMS, and presence.
* Footer contact (on every page): `DEV_NAME`, `DEV_EMAIL`, `DEV_PHONE`.
* **Verification / password-reset codes are delivered to the person's email inbox or phone SMS.**
  * Email: fill `MAIL_USER` and `MAIL_PASS` (Gmail App password) and copy PHPMailer's `src` folder to `PHPMailer/src`.
  * SMS: set `SMS_PROVIDER` to `'africastalking'` (fill `AT_USERNAME`, `AT_API_KEY`) or `'twilio'` (fill the three `TWILIO_*` values).
  * Open `http://localhost/dribbble/test_delivery.php`, type your own email or phone number and press *Send test*: it tells you exactly what is wrong if the message is not sent.
  * While email/SMS are not set up, the code is shown on the screen (test mode). When they work, set `SHOW_CODE_IF_SEND_FAILS = false` and `DEBUG_TOOLS = false`.

## 1c. Online status, chat, read ticks, reset password
* **Online / active:** a person is *Online* while they use the site (a heartbeat every 3 s, only while the tab is visible and they moved/typed in the last 5 minutes). Afterwards others see *Active 20 min ago*, *Active 2 h ago*... Shown on search cards, chats, letters and the chat header.
* **Chat** (`chat.php`): live text and voice messages, **typing…** and **recording a voice message…** shown to the other person, and ticks: **✓ Sent** and **✓✓ Read** (read = the other person opened the chat while looking at it).
* **Letters:** *My letters* shows **Read on <date>** or **Not read yet** for every letter you sent.
* **Forgot password** (`forgot_password.php`): sponsors get a 6-digit code by email/SMS; children (who have no email) confirm child number, full name and date of birth. 5 wrong tries lock the reset for 15 minutes.
* If you imported an older `dribbble.sql`, re-import it (new tables `messages`, `typing_status`, new columns).

## 2. Calls (audio / video / group)
* Calls use WebRTC. The camera and microphone only work on **http://localhost** or **https://**.
  To call from two different computers/phones you need HTTPS (XAMPP SSL, a hosting provider, or a tunnel such as ngrok).
* Signalling is done by PHP + MySQL (`call_api.php`, polling). Media goes directly between browsers.
* Group calls connect everyone to everyone: good for about 2-6 people.
* Two people behind strict firewalls/mobile networks may need a TURN server. Add one to the `ICE` list in `call.js`.
* **Sounds:** the person being called hears `assets/ringtone.wav` (looping) and the caller hears `assets/ringback.wav` until someone answers. Replace the files to change the sounds. Browsers only allow sound after the person has clicked once on the site; if sound is blocked the popup shows "Tap anywhere to hear the ringing sound".
* **Missed calls:** if the caller hangs up before you answer, or nobody answers for 45 seconds, it is saved as a missed call: red badge on *Calls*, a message on the home page, a pop-up message, and a "Missed calls" list with a *Call back* button. (If you imported an older `dribbble.sql`, run: `ALTER TABLE call_participants ADD missed_seen TINYINT(1) NOT NULL DEFAULT 0;`)
* The call timer (00:00) starts only when the other person joins, and the call history shows each call's duration. A call rings for 45 seconds (`RING_SECONDS` in `dbconnection.php`), then becomes "missed".
* **End Call** (red button) leaves the call. If fewer than two people remain, the call ends for everybody.

## 3. Who can contact whom
`ALLOW_ANY_CONTACT` in `dbconnection.php`:
`true` = search / write / call anyone (child, sponsor, any combination).  `false` = only child <-> sponsor.

## 4. Verification codes (sponsors)
* The sponsor chooses **Email** or **Phone** while registering. The code is valid for 10 minutes and can be copied / pasted.
* Email: download PHPMailer (https://github.com/PHPMailer/PHPMailer), copy its `src` folder to `PHPMailer/src`,
  create a Gmail *App password* and put it in `mailer.php`.
* SMS: create a Twilio account and fill `SMS_SID`, `SMS_TOKEN`, `SMS_FROM` in `sms.php`
  (another gateway, e.g. Africa's Talking, can replace `send_sms()`).
* Until email/SMS is configured the code is shown on the verify page (test mode).
* The app rejects badly written emails, domains that cannot receive mail, disposable emails, and fake-looking phone numbers
  (Rwanda numbers must be 072/073/078/079). Only the code itself proves a real inbox or phone, which is why it is required.

## 5. Large uploads (1 GB)
`.htaccess` sets the limits. If Apache shows a 500 error, delete the `php_value` lines and set in `php.ini`:
`upload_max_filesize=1024M`, `post_max_size=1030M`, `max_execution_time=600`, `memory_limit=512M`.

## 6. Translation (LibreTranslate)
    pip install libretranslate
    libretranslate --host 127.0.0.1 --port 5000
If it is offline, letters are sent untranslated and the sender sees a warning. Check that `rw` appears at http://localhost:5000/languages.

## 7. Notes
* Sound alerts and the ringtone start after the person's first click/tap on the page (browser rule).
* Attachments are stored with random names in `uploads/letters/` (blocked from direct access) and served only to the sender/receiver.
