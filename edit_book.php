<?php
$pageTitle = "Edit Book";
require_once "header.php";

if (!isset($_GET["id"]) || !ctype_digit($_GET["id"])) {
    header("Location: books.php");
    exit;
}

$id = (int)$_GET["id"];
$message = "";
$messageType = "";

// Fetch book
$stmt = $conn->prepare("SELECT * FROM books WHERE book_id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$book = $result->fetch_assoc();
$stmt->close();

if (!$book) {
    header("Location: books.php?error=not_found");
    exit;
}

$issued_copies = (int)$book["total_copies"] - (int)$book["available_copies"];

// Handle update
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $title = trim($_POST["title"] ?? "");
    $author = trim($_POST["author"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $barcode = trim($_POST["barcode"] ?? "");
    $total_copies = filter_input(INPUT_POST, "total_copies", FILTER_VALIDATE_INT);

    if ($title === "" || $total_copies === false || $total_copies === null || $total_copies < 1) {
        $message = "Please enter a title and at least one copy.";
        $messageType = "danger";
    } elseif ($total_copies < $issued_copies) {
        $message = "Total copies cannot be lower than the {$issued_copies} copy(ies) currently issued to students.";
        $messageType = "danger";
    } else {
        $available_copies = $total_copies - $issued_copies;

        $sql = "UPDATE books
                SET title = ?,
                    author = NULLIF(?, ''),
                    category = NULLIF(?, ''),
                    barcode = NULLIF(?, ''),
                    total_copies = ?,
                    available_copies = ?
                WHERE book_id = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssiii", $title, $author, $category, $barcode, $total_copies, $available_copies, $id);

        if ($stmt->execute()) {
            $stmt->close();
            header("Location: books.php?updated=1");
            exit;
        } else {
            $message = "Update failed. Check whether the barcode/ISBN is already in use.";
            $messageType = "danger";
            $stmt->close();
        }
    }

    $book["title"] = $title;
    $book["author"] = $author;
    $book["category"] = $category;
    $book["barcode"] = $barcode;
    $book["total_copies"] = $total_copies ?: $book["total_copies"];
}
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><span>✏️</span> Edit Book Details</h1>
        <p>Update title, author, category, or inventory quantities for <?= htmlspecialchars($book["title"]) ?>.</p>
    </div>
    <div class="page-header-actions">
        <a href="books.php" class="btn btn-secondary">
            ← Back to Books
        </a>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : '⚠️' ?></span>
        <div><?= htmlspecialchars($message) ?></div>
    </div>
<?php endif; ?>

<div class="content-card" style="max-width: 800px; margin: 0 auto;">
    <div class="card-header">
        <h2><span>📖</span> Book Information (#<?= (int)$book["book_id"] ?>)</h2>
        <span class="badge badge-primary">
            <?= $issued_copies ?> currently checked out
        </span>
    </div>
    <div class="card-body">
        <form method="post">
            <div class="form-grid">
                
                <div class="form-group full-width">
                    <label class="form-label">Book Title <span class="required">*</span></label>
                    <input type="text" name="title" class="form-control" value="<?= htmlspecialchars($book["title"]) ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Author / Creator</label>
                    <input type="text" name="author" class="form-control" value="<?= htmlspecialchars($book["author"] ?? "") ?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Subject / Category</label>
                    <input type="text" name="category" class="form-control" value="<?= htmlspecialchars($book["category"] ?? "") ?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Barcode / ISBN</label>
                    <input type="text" name="barcode" class="form-control" value="<?= htmlspecialchars($book["barcode"] ?? "") ?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Total Copies in Library <span class="required">*</span></label>
                    <input type="number" name="total_copies" class="form-control" min="<?= max(1, $issued_copies) ?>" value="<?= (int)$book["total_copies"] ?>" required>
                    <div class="form-hint">Must be at least <?= $issued_copies ?> (number of copies currently issued)</div>
                </div>

            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary btn-lg">
                    💾 Save Book Changes
                </button>
                <a href="books.php" class="btn btn-secondary btn-lg">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once "footer.php"; ?>
