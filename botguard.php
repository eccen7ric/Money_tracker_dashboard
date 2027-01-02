<?php
// Slows down and blocks automated scripts on the login and sign-up forms.
// Wrong tries are remembered per visitor address (stored scrambled) for 15 minutes.
const BOT_WINDOW = 900;   // 15 minutes
const BOT_ASK    = 3;     // after this many wrong tries, ask a sum
const BOT_BLOCK  = 10;    // after this many, block the address

function bot_log($action = 'count') {
    $file = __DIR__ . '/login-attempts.log';   // .htaccess and .gitignore already cover *.log
    $h = @fopen($file, 'c+');
    if (!$h) { error_log('Cannot write login-attempts.log'); return 0; }
    flock($h, LOCK_EX);
    $all = json_decode((string)stream_get_contents($h), true) ?: [];
    foreach ($all as $k => $times) {
        $all[$k] = array_values(array_filter($times, fn($t) => $t > time() - BOT_WINDOW));
        if (!$all[$k]) unset($all[$k]);
    }
    $who = substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''), 0, 20);
    if ($action === 'fail') $all[$who][] = time();
    if ($action === 'clear') unset($all[$who]);
    $count = count($all[$who] ?? []);
    ftruncate($h, 0); rewind($h);
    fwrite($h, json_encode($all));
    flock($h, LOCK_UN); fclose($h);
    return $count;
}

// returns an error message if the request looks automated, otherwise ''
function bot_check() {
    if (bot_log() >= BOT_BLOCK) {
        http_response_code(429);
        return 'Too many wrong tries. Wait 15 minutes.';
    }
    // a hidden box that people never see, but scripts tend to fill in
    if (($_POST['website'] ?? '') !== '') { bot_log('fail'); return 'Could not sign in.'; }
    // nobody fills the form in under a second and a half
    if (microtime(true) - ($_SESSION['form_shown'] ?? microtime(true)) < 1.5) return 'That was very fast. Please try again.';
    if (isset($_SESSION['sum']) && trim($_POST['sum'] ?? '') !== (string)$_SESSION['sum']) return 'The answer to the sum is wrong.';
    return '';
}

// the extra boxes to put inside the form
function bot_fields() {
    $_SESSION['form_shown'] = microtime(true);
    unset($_SESSION['sum']);
    echo '<div class="trap" aria-hidden="true"><label>Leave this empty <input name="website" tabindex="-1" autocomplete="off"></label></div>';
    if (bot_log() >= BOT_ASK) {
        $a = random_int(2, 9); $b = random_int(2, 9);
        $_SESSION['sum'] = $a + $b;
        echo "<label>What is $a + $b? <input name=\"sum\" inputmode=\"numeric\" required autocomplete=\"off\"></label>";
    }
}
