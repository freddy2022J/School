<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/book_category_service.php';
require_once __DIR__ . '/author_service.php';
require_once __DIR__ . '/publisher_service.php';

const BOOK_STATUSES = ['active', 'inactive', 'archived'];
const BOOK_LANGUAGES = ['english', 'kinyarwanda', 'french', 'other'];

function generate_unique_book_code(mysqli $conn): string
{
    do {
        $candidate = 'BK-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM books WHERE book_code = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

const BOOK_SELECT = "SELECT bk.*, bc.name AS category_name, a.name AS author_name, p.name AS publisher_name
    FROM books bk
    JOIN book_categories bc ON bc.id = bk.category_id
    LEFT JOIN authors a ON a.id = bk.author_id
    LEFT JOIN publishers p ON p.id = bk.publisher_id";

// Live-computed, never cached -- same "derive, don't cache" rule as every
// other module's balances/day-counts in this codebase.
function get_book_copy_counts(mysqli $conn, int $bookId): array
{
    $sql = "SELECT
            COUNT(*) AS total,
            SUM(status = 'available') AS available,
            SUM(status = 'borrowed') AS borrowed,
            SUM(status = 'lost') AS lost,
            SUM(status = 'damaged') AS damaged,
            SUM(status = 'reserved') AS reserved
        FROM book_copies WHERE book_id = ? AND is_deleted = 0";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $bookId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return [
        'total' => (int) ($row['total'] ?? 0),
        'available' => (int) ($row['available'] ?? 0),
        'borrowed' => (int) ($row['borrowed'] ?? 0),
        'lost' => (int) ($row['lost'] ?? 0),
        'damaged' => (int) ($row['damaged'] ?? 0),
        'reserved' => (int) ($row['reserved'] ?? 0),
    ];
}

function book_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'book_code' => (string) $row['book_code'],
        'isbn' => $row['isbn'],
        'title' => (string) $row['title'],
        'category_id' => (int) $row['category_id'],
        'category_name' => (string) $row['category_name'],
        'author_id' => isset($row['author_id']) ? (int) $row['author_id'] : null,
        'author_name' => $row['author_name'],
        'publisher_id' => isset($row['publisher_id']) ? (int) $row['publisher_id'] : null,
        'publisher_name' => $row['publisher_name'],
        'edition' => $row['edition'],
        'language' => (string) $row['language'],
        'publication_year' => isset($row['publication_year']) ? (int) $row['publication_year'] : null,
        'shelf_number' => $row['shelf_number'],
        'shelf_position' => $row['shelf_position'],
        'keywords' => $row['keywords'],
        'description' => $row['description'],
        'cover_image_path' => $row['cover_image_path'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_book(mysqli $conn, int $id): ?array
{
    $sql = BOOK_SELECT . ' WHERE bk.id = ? AND bk.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get book prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    $book = book_row_to_array($row);
    $book['copies'] = get_book_copy_counts($conn, $id);

    return $book;
}

function get_books(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['bk.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(bk.book_code LIKE ? OR bk.isbn LIKE ? OR bk.title LIKE ? OR bk.keywords LIKE ? OR a.name LIKE ? OR p.name LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
        $types .= 'ssssss';
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $where[] = 'bk.category_id = ?';
        $params[] = $categoryId;
        $types .= 'i';
    }

    $authorId = (int) ($filters['author_id'] ?? 0);
    if ($authorId > 0) {
        $where[] = 'bk.author_id = ?';
        $params[] = $authorId;
        $types .= 'i';
    }

    $publisherId = (int) ($filters['publisher_id'] ?? 0);
    if ($publisherId > 0) {
        $where[] = 'bk.publisher_id = ?';
        $params[] = $publisherId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, BOOK_STATUSES, true)) {
        $where[] = 'bk.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $language = (string) ($filters['language'] ?? '');
    if ($language !== '') {
        $where[] = 'bk.language = ?';
        $params[] = $language;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM books bk
        JOIN book_categories bc ON bc.id = bk.category_id
        LEFT JOIN authors a ON a.id = bk.author_id
        LEFT JOIN publishers p ON p.id = bk.publisher_id';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT bk.*, bc.name AS category_name, a.name AS author_name, p.name AS publisher_name
                $joinBase WHERE $whereSql ORDER BY bk.title ASC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $book = book_row_to_array($row);
            $book['copies'] = get_book_copy_counts($conn, $book['id']);
            $items[] = $book;
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function validate_book_input(array $input): array
{
    $errors = [];

    $title = normalize_string($input['title'] ?? '', 255);
    $categoryId = (int) ($input['category_id'] ?? 0);
    $numberOfCopies = (int) ($input['number_of_copies'] ?? 0);

    if ($title === '') {
        $errors['title'] = 'Book title is required.';
    }
    if ($categoryId <= 0) {
        $errors['category_id'] = 'Category is required.';
    }
    if ($numberOfCopies <= 0) {
        $errors['number_of_copies'] = 'Number of copies must be greater than zero.';
    }

    return $errors;
}

function create_book(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_book_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $title = normalize_string($input['title'], 255);
    $isbn = normalize_string((string) ($input['isbn'] ?? ''), 30) ?: null;
    $categoryId = (int) $input['category_id'];
    $authorId = (int) ($input['author_id'] ?? 0) ?: null;
    $publisherId = (int) ($input['publisher_id'] ?? 0) ?: null;
    $edition = normalize_string((string) ($input['edition'] ?? ''), 50) ?: null;
    $language = normalize_string((string) ($input['language'] ?? 'english'), 50) ?: 'english';
    $publicationYear = (int) ($input['publication_year'] ?? 0) ?: null;
    $shelfNumber = normalize_string((string) ($input['shelf_number'] ?? ''), 30) ?: null;
    $shelfPosition = normalize_string((string) ($input['shelf_position'] ?? ''), 30) ?: null;
    $keywords = normalize_string((string) ($input['keywords'] ?? ''), 255) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;
    $numberOfCopies = (int) $input['number_of_copies'];
    $bookCode = generate_unique_book_code($conn);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO books (book_code, isbn, title, category_id, author_id, publisher_id, edition, language, publication_year, shelf_number, shelf_position, keywords, description, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create book prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create book.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'sssiiississssi',
        $bookCode, $isbn, $title, $categoryId, $authorId, $publisherId, $edition, $language,
        $publicationYear, $shelfNumber, $shelfPosition, $keywords, $description, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create book failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create book.'];
    }

    for ($i = 1; $i <= $numberOfCopies; $i++) {
        $copyNumber = (string) $i;
        $copyStmt = mysqli_prepare($conn, 'INSERT INTO book_copies (book_id, copy_number, acquisition_date, created_by) VALUES (?, ?, CURDATE(), ?)');
        mysqli_stmt_bind_param($copyStmt, 'isi', $newId, $copyNumber, $actorUserId);
        mysqli_stmt_execute($copyStmt);
        mysqli_stmt_close($copyStmt);
    }

    $ledgerStmt = mysqli_prepare($conn, 'INSERT INTO library_inventory (book_id, adjustment_type, quantity, notes, performed_by) VALUES (?, "initial", ?, ?, ?)');
    $ledgerNotes = 'Initial stock on book creation';
    mysqli_stmt_bind_param($ledgerStmt, 'iisi', $newId, $numberOfCopies, $ledgerNotes, $actorUserId);
    mysqli_stmt_execute($ledgerStmt);
    mysqli_stmt_close($ledgerStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'BOOK_CREATE', 'books', $newId, null, ['book_code' => $bookCode, 'title' => $title, 'copies' => $numberOfCopies]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create book.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Book ' . $bookCode . ' created with ' . $numberOfCopies . ' cop' . ($numberOfCopies === 1 ? 'y' : 'ies') . '.', 'data' => ['id' => $newId]];
}

function update_book(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_book($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Book not found.'];
    }

    $errors = validate_book_input(array_merge($input, ['number_of_copies' => 1]));
    unset($errors['number_of_copies']);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $title = normalize_string($input['title'], 255);
    $isbn = normalize_string((string) ($input['isbn'] ?? ''), 30) ?: null;
    $categoryId = (int) $input['category_id'];
    $authorId = (int) ($input['author_id'] ?? 0) ?: null;
    $publisherId = (int) ($input['publisher_id'] ?? 0) ?: null;
    $edition = normalize_string((string) ($input['edition'] ?? ''), 50) ?: null;
    $language = normalize_string((string) ($input['language'] ?? 'english'), 50) ?: 'english';
    $publicationYear = (int) ($input['publication_year'] ?? 0) ?: null;
    $shelfNumber = normalize_string((string) ($input['shelf_number'] ?? ''), 30) ?: null;
    $shelfPosition = normalize_string((string) ($input['shelf_position'] ?? ''), 30) ?: null;
    $keywords = normalize_string((string) ($input['keywords'] ?? ''), 255) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE books SET isbn = ?, title = ?, category_id = ?, author_id = ?, publisher_id = ?, edition = ?, language = ?, publication_year = ?, shelf_number = ?, shelf_position = ?, keywords = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'ssiiississssi',
        $isbn, $title, $categoryId, $authorId, $publisherId, $edition, $language,
        $publicationYear, $shelfNumber, $shelfPosition, $keywords, $description, $id
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update book failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update book.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'BOOK_UPDATE', 'books', $id, $before, ['title' => $title, 'category_id' => $categoryId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update book.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Book updated.'];
}

function set_book_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, BOOK_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_book($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Book not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE books SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BOOK_STATUS_CHANGE', 'books', $id, ['status' => $before['status']], ['status' => $status])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}

function delete_book(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_book($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Book not found.'];
    }

    $checkStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM book_borrowings WHERE book_id = ? AND status IN ('borrowed','overdue')");
    mysqli_stmt_bind_param($checkStmt, 'i', $id);
    mysqli_stmt_execute($checkStmt);
    $activeLoans = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))['cnt'] ?? 0);
    mysqli_stmt_close($checkStmt);

    if ($activeLoans > 0) {
        return ['success' => false, 'message' => 'This book has copies currently on loan. It cannot be deleted until all copies are returned.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE books SET is_deleted = 1, status = "archived", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BOOK_DELETE', 'books', $id, $before, null)) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete book.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Book archived.'];
}

function upload_book_cover(mysqli $conn, int $actorUserId, int $bookId, array $file): array
{
    $book = get_book($conn, $bookId);
    if ($book === null) {
        return ['success' => false, 'message' => 'Book not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png'], BOOK_COVER_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }

    $publicPath = BOOK_COVER_PUBLIC_PATH . '/' . $result['data']['stored_name'];

    $stmt = mysqli_prepare($conn, 'UPDATE books SET cover_image_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $publicPath, $bookId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save cover image.'];
    }

    insert_audit_log($conn, $actorUserId, 'BOOK_COVER_UPDATE', 'books', $bookId, ['cover_image_path' => $book['cover_image_path']], ['cover_image_path' => $publicPath]);

    if (!empty($book['cover_image_path'])) {
        $oldFile = BOOK_COVER_STORAGE_PATH . '/' . basename((string) $book['cover_image_path']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['success' => true, 'message' => 'Cover image uploaded.', 'data' => ['cover_image_path' => $publicPath]];
}
