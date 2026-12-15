<?php
require_once 'layout.php';
require_once 'mailer.php';
require_lang();
if (current_user()) { header('Location: dashboard.php'); exit; }
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['child', 'sponsor'], true)) { header('Location: role.php'); exit; }

$errors = [];          // field => message (shown under the field AND in the summary at the top)
$v = ['full_name' => '', 'username' => '', 'child_number' => '', 'contact_info' => '', 'contact_method' => 'email',
      'gender' => '', 'day' => '', 'month' => '', 'year' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) $v[$k] = trim($_POST[$k] ?? '');
    $pass = $_POST['password'] ?? '';
    $v['contact_method'] = $v['contact_method'] === 'phone' ? 'phone' : 'email';

    if ($v['full_name'] === '') $errors['full_name'] = t('err_name_required');

    if (!valid_username($v['username'])) $errors['username'] = t('err_username');
    elseif (row('SELECT id FROM users WHERE username=?', 's', $v['username'])) {
        $sug = preg_replace('/[^A-Za-z0-9]+$/', '', $v['username']) . random_int(10, 99) . '!';
        $errors['username'] = tf('err_username_taken', $v['username'], $sug);
    }

    if (!in_array($v['gender'], ['male', 'female'], true)) $errors['gender'] = t('err_pick_gender');
    if (!valid_dob($v['day'], $v['month'], $v['year'])) $errors['dob'] = t('err_dob');
    if (strlen($pass) < 6) $errors['password'] = t('err_password');
    $dob = sprintf('%04d-%02d-%02d', (int)$v['year'], (int)$v['month'], (int)$v['day']);
    if (!isset($errors['dob']) && $role === 'sponsor' && age_from($dob) < 18) $errors['dob'] = t('err_age');

    if ($role === 'child') {
        $v['child_number'] = strtoupper(preg_replace('/\s+/', '', $v['child_number']));
        if (!preg_match('/^RW-388-\d{3}$/', $v['child_number'])) $errors['child_number'] = t('err_child_number');
        elseif (row('SELECT id FROM users WHERE child_number=?', 's', $v['child_number'])) $errors['child_number'] = tf('err_child_taken', $v['child_number']);
    } else {
        $c = check_contact($v['contact_info'], $v['contact_method']);
        if (!$c['ok']) $errors['contact_info'] = t($c['err']); else $v['contact_info'] = $c['value'];
    }

    if (!$errors) {
        $img      = save_profile_image();              // device upload or camera snapshot (optional)
        $hash     = password_hash($pass, PASSWORD_DEFAULT);
        $childNo  = $role === 'child' ? $v['child_number'] : null;
        $contact  = $role === 'sponsor' ? $v['contact_info'] : null;
        $verified = $role === 'child' ? 1 : 0;
        $lang     = cur_lang();
        $st = db('INSERT INTO users (role,full_name,username,child_number,contact_info,gender,dob,password,profile_image,language,is_verified)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?)', 'ssssssssssi',
                  $role, $v['full_name'], $v['username'], $childNo, $contact, $v['gender'], $dob, $hash, $img, $lang, $verified);
        if ($st && $st->affected_rows === 1) {
            $id = $st->insert_id;
            if ($role === 'child') {
                login_user($id);
                header('Location: dashboard.php?welcome=1');
            } else {
                issue_verification_code(['id' => $id, 'contact_info' => $contact, 'full_name' => $v['full_name']]);
                header('Location: verify_code.php');
            }
            exit;
        }
        delete_profile_image($img);
        $errors['username'] = t('err_taken');            // lost a race with someone using the same name
    }
}

function ferr($k) {
    global $errors;
    return isset($errors[$k]) ? '<div class="field-error">' . icon('x', 16) . '<span>' . e($errors[$k]) . '</span></div>' : '';
}
function fcls($k) { global $errors; return isset($errors[$k]) ? ' has-error' : ''; }

auth_start(t('register'), ['step' => 3, 'wide' => true, 'switcher' => 'register.php']);
$months = month_names();
$isEmail = $v['contact_method'] === 'email';
?>
<h1><?= $role === 'child' ? '🧒' : '🤝' ?> <?= e(t('register')) ?> · <?= e(t($role)) ?></h1>
<p class="muted"><?= e(t($role === 'child' ? 'reg_intro_child' : 'reg_intro_sponsor')) ?> <small>(<?= e(t('required_note')) ?>)</small></p>

<?php if ($errors): ?>
  <div class="alert alert-err" role="alert"><?= icon('x', 22) ?><div>
    <strong><?= e(t('err_not_created')) ?></strong>
    <ul class="err-list"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    <?php if (isset($errors['child_number']) && strpos($errors['child_number'], $v['child_number']) !== false && $role === 'child'): ?>
      <a class="btn btn-soft btn-sm" href="login.php"><?= icon('right', 16) ?> <?= e(t('login')) ?></a>
    <?php endif; ?>
  </div></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" autocomplete="off" class="form" id="regForm" novalidate>
  <div class="pic-box">
    <div id="picPreview" class="pic-preview"><span><?= icon('user', 40) ?></span></div>
    <div class="pic-actions">
      <strong><?= e(t('profile_picture')) ?></strong>
      <small class="muted"><?= e(t('hint_photo')) ?></small>
      <div class="btn-row">
        <label class="btn btn-soft"><?= icon('plus', 18) ?> <?= e(t('choose_photo')) ?>
          <input type="file" name="profile_image" id="picFile" accept="image/*" hidden></label>
        <button type="button" class="btn btn-soft" id="camStart"><?= icon('camera', 18) ?> <?= e(t('take_photo')) ?></button>
      </div>
      <div id="camBox" class="cam-box hidden">
        <video id="camVideo" autoplay playsinline muted></video>
        <button type="button" class="btn btn-primary" id="camShot"><?= icon('camera', 18) ?> <?= e(t('capture')) ?></button>
      </div>
      <canvas id="camCanvas" class="hidden"></canvas>
      <input type="hidden" name="camera_data" id="cameraData">
    </div>
  </div>

  <div class="field<?= fcls('full_name') ?>"><label for="full_name"><?= e(t('full_name')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('user', 20) ?></span>
      <input type="text" id="full_name" name="full_name" maxlength="100" autocomplete="name" value="<?= e($v['full_name']) ?>"></div>
    <?= ferr('full_name') ?></div>

  <div class="field<?= fcls('username') ?>"><label for="username"><?= e(t('username')) ?> *</label>
    <div class="input-wrap"><span class="ii">@</span>
      <input type="text" id="username" name="username" maxlength="30" data-check="username" value="<?= e($v['username']) ?>"></div>
    <div class="live-msg" data-for="username"></div>
    <small><?= e(t('hint_username')) ?></small><?= ferr('username') ?></div>

  <?php if ($role === 'child'): ?>
    <div class="field<?= fcls('child_number') ?>"><label for="child_number"><?= e(t('child_number')) ?> *</label>
      <div class="input-wrap"><span class="ii">#</span>
        <input type="text" id="child_number" name="child_number" placeholder="RW-388-001" maxlength="10" data-check="child_number" value="<?= e($v['child_number']) ?>"></div>
      <div class="live-msg" data-for="child_number"></div>
      <small><?= e(t('hint_child')) ?></small><?= ferr('child_number') ?></div>
  <?php else: ?>
    <div class="field<?= fcls('contact_info') ?>"><label><?= e(t('verify_via')) ?> *</label>
      <div class="method-tabs" role="radiogroup">
        <label class="mt"><input type="radio" name="contact_method" value="email" <?= $isEmail ? 'checked' : '' ?>><span><?= icon('mail', 18) ?> <?= e(t('method_email')) ?></span></label>
        <label class="mt"><input type="radio" name="contact_method" value="phone" <?= !$isEmail ? 'checked' : '' ?>><span><?= icon('phone', 18) ?> <?= e(t('method_phone')) ?></span></label>
      </div>
      <div class="input-wrap"><span class="ii" id="contactIco"><?= icon($isEmail ? 'mail' : 'phone', 20) ?></span>
        <input type="text" id="contact_info" name="contact_info" maxlength="150" inputmode="<?= $isEmail ? 'email' : 'tel' ?>"
               data-check="contact" value="<?= e($v['contact_info']) ?>"
               data-ph-email="name@gmail.com" data-ph-phone="+250 788 123 456"
               placeholder="<?= $isEmail ? 'name@gmail.com' : '+250 788 123 456' ?>"></div>
      <div class="live-msg" data-for="contact"></div>
      <small id="contactHint" data-email="<?= e(t('hint_email')) ?>" data-phone="<?= e(t('hint_phone')) ?>"><?= e($isEmail ? t('hint_email') : t('hint_phone')) ?></small>
      <?= ferr('contact_info') ?></div>
  <?php endif; ?>

  <div class="field<?= fcls('gender') ?>"><label><?= e(t('gender')) ?> *</label>
    <div class="radio-row">
      <label class="radio-card"><input type="radio" name="gender" value="male" <?= $v['gender'] === 'male' ? 'checked' : '' ?>> <span>♂ <?= e(t('male')) ?></span></label>
      <label class="radio-card"><input type="radio" name="gender" value="female" <?= $v['gender'] === 'female' ? 'checked' : '' ?>> <span>♀ <?= e(t('female')) ?></span></label>
    </div><?= ferr('gender') ?></div>

  <div class="field<?= fcls('dob') ?>"><label><?= e(t('dob')) ?> *</label>
    <div class="dob-row">
      <select name="day" aria-label="<?= e(t('day')) ?>">
        <option value=""><?= e(t('day')) ?></option>
        <?php for ($d = 1; $d <= 31; $d++): ?><option value="<?= $d ?>" <?= (string)$d === $v['day'] ? 'selected' : '' ?>><?= $d ?></option><?php endfor; ?>
      </select>
      <select name="month" aria-label="<?= e(t('month')) ?>">
        <option value=""><?= e(t('month')) ?></option>
        <?php foreach ($months as $i => $mn): ?><option value="<?= $i + 1 ?>" <?= (string)($i + 1) === $v['month'] ? 'selected' : '' ?>><?= e($mn) ?></option><?php endforeach; ?>
      </select>
      <select name="year" aria-label="<?= e(t('year')) ?>">
        <option value=""><?= e(t('year')) ?></option>
        <?php for ($y = (int)date('Y'); $y >= 1920; $y--): ?><option value="<?= $y ?>" <?= (string)$y === $v['year'] ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?>
      </select>
    </div><?= ferr('dob') ?></div>

  <div class="field<?= fcls('password') ?>"><label for="pw"><?= e(t('password')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span>
      <input type="password" name="password" id="pw" autocomplete="new-password">
      <?= eye_btn('pw') ?></div>
    <small><?= e(t('hint_password')) ?></small><?= ferr('password') ?></div>

  <div class="row-between">
    <a class="btn btn-ghost" href="role.php"><?= icon('left', 18) ?> <?= e(t('back')) ?></a>
    <button class="btn btn-primary btn-lg" type="submit"><?= e($role === 'child' ? t('register') : t('submit')) ?> <?= icon('right', 18) ?></button>
  </div>
</form>
<p class="center small"><?= e(t('have_account')) ?> <a href="login.php"><?= e(t('login')) ?></a></p>
<?php auth_end(); ?>
