<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

require_guest();

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$error = '';
$lockoutInfo = null;
$needsBootstrap = !has_any_user_account($conn);

$redirectParam = (string) ($_GET['redirect'] ?? ($_POST['redirect'] ?? ''));
$safeRedirect = is_safe_local_redirect_path($redirectParam) ? $redirectParam : '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = $_POST['csrf_token'] ?? null;
    $honeypot = (string) ($_POST['website'] ?? '');

    if (!csrf_validate($token)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif ($honeypot !== '') {
        // Bot filled the trap field; fail exactly like bad credentials, no tell.
        $error = 'Invalid credentials.';
    } else {
        $identifier = normalize_string($_POST['identifier'] ?? '', 190);
        $password = (string) ($_POST['password'] ?? '');
        $rememberMe = !empty($_POST['remember_me']);

        $result = auth_login($conn, $identifier, $password, false);
        if (!empty($result['success'])) {
            if ($rememberMe) {
                create_remember_me($conn, (int) $result['user']['id']);
            }
            $destination = $safeRedirect !== '' ? $safeRedirect : (string) ($result['redirect_to'] ?? '/School/dashboard.php');
            redirect_to($destination);
        }

        $error = (string) ($result['message'] ?? 'Login failed.');
        $lockoutInfo = get_login_lockout_info($conn, normalize_string($identifier, 100), get_client_ip());
    }
}

$csrf = csrf_token();
$pageTitle = 'Login';
require __DIR__ . '/../../app/includes/header.php';
?>
<div class="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-blue-950 via-blue-900 to-slate-900">
    <div class="w-full max-w-md">
        <div class="flex justify-center mb-6">
            <?php if (!empty($schoolLogoPath)): ?>
                <div class="h-14 w-14 rounded-2xl bg-white/10 flex items-center justify-center ring-1 ring-white/20 overflow-hidden">
                    <img src="<?= h($schoolLogoPath) ?>" alt="<?= h($schoolName) ?>" class="h-full w-full object-contain">
                </div>
            <?php else: ?>
                <div class="h-14 w-14 rounded-2xl bg-white/10 flex items-center justify-center ring-1 ring-white/20">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="1.8" class="h-7 w-7">
                        <path d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
            <?php endif; ?>
        </div>

        <div class="w-full bg-white shadow-2xl rounded-2xl p-8">
            <h1 class="text-2xl font-bold text-slate-800 text-center"><?= h($schoolName) ?></h1>
            <p class="text-sm text-slate-500 mt-1 text-center">Sign in with your staff or parent account.</p>

            <?php if ($error !== ''): ?>
                <div class="mt-5 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm" role="alert">
                    <?= h($error) ?>
                    <?php if ($lockoutInfo !== null && $lockoutInfo['locked'] && $lockoutInfo['locked_until'] !== null): ?>
                        <div class="mt-1 text-xs text-red-600">Try again after <?= h(date('H:i', strtotime((string) $lockoutInfo['locked_until']))) ?>.</div>
                    <?php elseif ($lockoutInfo !== null && !$lockoutInfo['locked'] && $lockoutInfo['attempts_remaining'] <= 2): ?>
                        <div class="mt-1 text-xs text-red-600"><?= (int) $lockoutInfo['attempts_remaining'] ?> attempt<?= $lockoutInfo['attempts_remaining'] === 1 ? '' : 's' ?> remaining before temporary lockout.</div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="post" class="mt-6 space-y-4" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <?php if ($safeRedirect !== ''): ?>
                    <input type="hidden" name="redirect" value="<?= h($safeRedirect) ?>">
                <?php endif; ?>

                <!-- Honeypot: hidden from real users, invisible to screen readers, irresistible to bots -->
                <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
                    <label>Website<input type="text" name="website" tabindex="-1" autocomplete="off" value=""></label>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Username or Email</label>
                    <input name="identifier" type="text" required autocomplete="username" autofocus
                           class="mt-1 w-full rounded-lg border-slate-300 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Password</label>
                    <div class="relative mt-1">
                        <input id="password" name="password" type="password" required autocomplete="current-password"
                               class="w-full rounded-lg border-slate-300 pr-16 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <button type="button" id="togglePassword"
                                class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-slate-500 hover:text-slate-700">
                            Show
                        </button>
                    </div>
                </div>

                <div class="flex items-center">
                    <input id="remember_me" name="remember_me" type="checkbox" value="1"
                           class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-500">
                    <label for="remember_me" class="ml-2 text-sm text-slate-600">Remember me on this device</label>
                </div>

                <button type="submit" id="submitBtn"
                        class="w-full rounded-lg bg-blue-800 hover:bg-blue-700 text-white py-2.5 font-medium transition disabled:opacity-60 disabled:cursor-not-allowed">
                    Sign In
                </button>

                <div class="flex items-center justify-between text-sm">
                    <a href="/School/modules/authentication/forgot_password.php" class="text-blue-700 hover:underline">Forgot password?</a>
                    <?php if ($needsBootstrap): ?>
                        <a href="/School/modules/authentication/bootstrap_admin.php" class="text-amber-700 hover:underline">Create first super admin</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <p class="text-center text-xs text-white/50 mt-6">&copy; <?= date('Y') ?> <?= h(APP_NAME) ?></p>
    </div>
</div>
<script>
    document.getElementById('togglePassword').addEventListener('click', function () {
        var input = document.getElementById('password');
        var showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        this.textContent = showing ? 'Show' : 'Hide';
    });

    document.querySelector('form').addEventListener('submit', function () {
        var btn = document.getElementById('submitBtn');
        btn.disabled = true;
        btn.textContent = 'Signing in...';
    });
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
