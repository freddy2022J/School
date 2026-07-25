<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/school_profile_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'branding.manage', false);

$school = get_primary_school($conn);
if ($school === null) {
    http_response_code(500);
    exit('No school profile exists. Contact your system administrator.');
}
$schoolId = (int) $school['id'];

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'upload_logo' && !empty($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $result = upload_school_logo($conn, $userId, $schoolId, $_FILES['logo']);
        } elseif ($action === 'delete_logo') {
            $result = delete_school_logo($conn, $userId, $schoolId);
        } elseif ($action === 'upload_stamp' && !empty($_FILES['stamp']) && ($_FILES['stamp']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $result = upload_school_stamp($conn, $userId, $schoolId, $_FILES['stamp']);
        } elseif ($action === 'delete_stamp') {
            $result = delete_school_stamp($conn, $userId, $schoolId);
        } elseif ($action === 'upload_signature' && !empty($_FILES['signature']) && ($_FILES['signature']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $result = upload_school_signature($conn, $userId, $schoolId, $_FILES['signature']);
        } elseif ($action === 'delete_signature') {
            $result = delete_school_signature($conn, $userId, $schoolId);
        } elseif ($action === 'upload_letterhead' && !empty($_FILES['letterhead']) && ($_FILES['letterhead']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $result = upload_school_letterhead($conn, $userId, $schoolId, $_FILES['letterhead']);
        } elseif ($action === 'delete_letterhead') {
            $result = delete_school_letterhead($conn, $userId, $schoolId);
        } elseif ($action === 'update_color') {
            $result = update_school_branding($conn, $userId, $schoolId, $_POST);
        } elseif (str_starts_with($action, 'upload_')) {
            $result = ['success' => false, 'message' => 'Please choose a file.'];
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
        $school = get_school($conn, $schoolId);
    }
}

$colorSwatch = [
    'blue' => 'bg-blue-600', 'green' => 'bg-green-600', 'amber' => 'bg-amber-500',
    'red' => 'bg-red-600', 'violet' => 'bg-violet-600', 'slate' => 'bg-slate-600',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Branding';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Branding</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                <!-- Logo -->
                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Logo</h2>
                    <div class="flex items-center justify-center h-32 rounded-lg border border-dashed border-slate-300 bg-slate-50 mb-3 overflow-hidden">
                        <?php if (!empty($school['logo_path'])): ?>
                            <img src="<?= h((string) $school['logo_path']) ?>?v=<?= time() ?>" alt="Logo" class="max-h-full max-w-full object-contain">
                        <?php else: ?>
                            <span class="text-slate-400 text-sm">No logo set</span>
                        <?php endif; ?>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="space-y-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="upload_logo">
                        <input type="file" name="logo" accept="image/png,image/jpeg" class="block w-full text-xs">
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium"><?= !empty($school['logo_path']) ? 'Replace' : 'Upload' ?></button>
                    </form>
                    <?php if (!empty($school['logo_path'])): ?>
                        <form method="post" class="mt-2" onsubmit="return confirm('Remove the current logo?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="delete_logo">
                            <button class="text-xs text-red-600 hover:underline">Remove logo</button>
                        </form>
                    <?php endif; ?>
                    <p class="text-xs text-slate-400 mt-2">Public branding, shown on login/header/sidebar. PNG or JPG, up to <?= (int) (MAX_UPLOAD_BYTES / 1024 / 1024) ?>MB.</p>
                </div>

                <!-- Stamp -->
                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">School Stamp</h2>
                    <div class="flex items-center justify-center h-32 rounded-lg border border-dashed border-slate-300 bg-slate-50 mb-3 overflow-hidden">
                        <?php if (!empty($school['stamp_path'])): ?>
                            <img src="/School/modules/settings/branding_asset.php?type=stamp&v=<?= time() ?>" alt="Stamp" class="max-h-full max-w-full object-contain">
                        <?php else: ?>
                            <span class="text-slate-400 text-sm">No stamp set</span>
                        <?php endif; ?>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="space-y-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="upload_stamp">
                        <input type="file" name="stamp" accept="image/png,image/jpeg" class="block w-full text-xs">
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium"><?= !empty($school['stamp_path']) ? 'Replace' : 'Upload' ?></button>
                    </form>
                    <?php if (!empty($school['stamp_path'])): ?>
                        <form method="post" class="mt-2" onsubmit="return confirm('Remove the current stamp?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="delete_stamp">
                            <button class="text-xs text-red-600 hover:underline">Remove stamp</button>
                        </form>
                    <?php endif; ?>
                    <p class="text-xs text-slate-400 mt-2">Access-controlled, not publicly reachable. PNG or JPG.</p>
                </div>

                <!-- Signature -->
                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Principal Signature</h2>
                    <div class="flex items-center justify-center h-32 rounded-lg border border-dashed border-slate-300 bg-slate-50 mb-3 overflow-hidden">
                        <?php if (!empty($school['signature_path'])): ?>
                            <img src="/School/modules/settings/branding_asset.php?type=signature&v=<?= time() ?>" alt="Signature" class="max-h-full max-w-full object-contain">
                        <?php else: ?>
                            <span class="text-slate-400 text-sm">No signature set</span>
                        <?php endif; ?>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="space-y-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="upload_signature">
                        <input type="file" name="signature" accept="image/png,image/jpeg" class="block w-full text-xs">
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium"><?= !empty($school['signature_path']) ? 'Replace' : 'Upload' ?></button>
                    </form>
                    <?php if (!empty($school['signature_path'])): ?>
                        <form method="post" class="mt-2" onsubmit="return confirm('Remove the current signature?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="delete_signature">
                            <button class="text-xs text-red-600 hover:underline">Remove signature</button>
                        </form>
                    <?php endif; ?>
                    <p class="text-xs text-slate-400 mt-2">Access-controlled, not publicly reachable. PNG or JPG.</p>
                </div>

                <!-- Letterhead -->
                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Letterhead</h2>
                    <div class="flex items-center justify-center h-32 rounded-lg border border-dashed border-slate-300 bg-slate-50 mb-3 overflow-hidden">
                        <?php if (!empty($school['letterhead_path'])): ?>
                            <img src="/School/modules/settings/branding_asset.php?type=letterhead&v=<?= time() ?>" alt="Letterhead" class="max-h-full max-w-full object-contain">
                        <?php else: ?>
                            <span class="text-slate-400 text-sm">No letterhead set</span>
                        <?php endif; ?>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="space-y-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="upload_letterhead">
                        <input type="file" name="letterhead" accept="image/png,image/jpeg,application/pdf" class="block w-full text-xs">
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium"><?= !empty($school['letterhead_path']) ? 'Replace' : 'Upload' ?></button>
                    </form>
                    <?php if (!empty($school['letterhead_path'])): ?>
                        <form method="post" class="mt-2" onsubmit="return confirm('Remove the current letterhead?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="delete_letterhead">
                            <button class="text-xs text-red-600 hover:underline">Remove letterhead</button>
                        </form>
                    <?php endif; ?>
                    <p class="text-xs text-slate-400 mt-2">Access-controlled, not publicly reachable. PNG, JPG or PDF (preview only shown for images).</p>
                </div>
            </div>

            <div class="bg-white shadow rounded-xl p-5">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Accent Color</h2>
                <p class="text-xs text-slate-400 mb-3">Applied to the sidebar's active item and primary buttons throughout the system.</p>
                <form method="post" class="flex items-center gap-4 flex-wrap">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="update_color">
                    <?php foreach (SCHOOL_ACCENT_COLORS as $color): ?>
                        <label class="flex flex-col items-center gap-1 cursor-pointer">
                            <span class="h-8 w-8 rounded-full <?= $colorSwatch[$color] ?> ring-2 ring-offset-2 <?= ($school['accent_color'] ?? 'blue') === $color ? 'ring-slate-800' : 'ring-transparent' ?>"></span>
                            <input type="radio" name="accent_color" value="<?= h($color) ?>" <?= ($school['accent_color'] ?? 'blue') === $color ? 'checked' : '' ?> class="sr-only">
                            <span class="text-xs text-slate-600 capitalize"><?= h($color) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <button class="ml-auto bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2 text-sm font-medium">Save Color</button>
                </form>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
