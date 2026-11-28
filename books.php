<?php
$pageTitle = "Manage Books Catalog";
require_once "header.php";

$message = "";
$messageType = "";

// Handle query alerts
if (isset($_GET["updated"])) {
    $message = "Book information updated successfully!";
    $messageType = "success";
} elseif (isset($_GET["deleted"])) {
    $message = "Book removed from catalog successfully!";
    $messageType = "success";
} elseif (isset($_GET["error"]) && $_GET["error"] === "has_issues") {
    $message = "This book cannot be deleted because it has active or historical borrowing records.";
    $messageType = "danger";
} elseif (isset($_GET["error"]) && $_GET["error"] === "not_found") {
    $message = "Book not found or already removed.";
    $messageType = "warning";
}

// Add new book
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action_add_book"])) {
    $title = trim($_POST["title"] ?? "");
    $author = trim($_POST["author"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $barcode = trim($_POST["barcode"] ?? "");
    $total_copies = (int)($_POST["total_copies"] ?? 1);

    if ($title === "" || $total_copies < 1) {
        $message = "Please enter a book title and at least one copy.";
        $messageType = "danger";
    } else {
        $available_copies = $total_copies;

        $sql = "INSERT INTO books (title, author, category, barcode, total_copies, available_copies)
                VALUES (?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), ?, ?)";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssii", $title, $author, $category, $barcode, $total_copies, $available_copies);

        if ($stmt->execute()) {
            $message = "Book '<strong>" . htmlspecialchars($title) . "</strong>' added successfully with {$total_copies} copy(ies)!";
            $messageType = "success";
        } else {
            $message = "Unable to add book. Check whether the barcode/ISBN is already registered.";
            $messageType = "danger";
        }
        $stmt->close();
    }
}

// Fetch all books
$result = $conn->query("SELECT * FROM books ORDER BY book_id DESC");
$totalCatalogCount = $conn->query("SELECT COUNT(*) AS total, SUM(total_copies) AS total_copies, SUM(available_copies) AS avail FROM books")->fetch_assoc();
?>

<div class="page-header">
    <div class="page-header-text">
        <h1><span>📚</span> Books Catalog Management</h1>
        <p>Maintain your library collection, track available copy inventories, and manage ISBNs & barcodes.</p>
    </div>
    <div class="page-header-actions">
        <span class="badge badge-primary" style="font-size: 13px; padding: 7px 12px;">
            Total Titles: <?= (int)($totalCatalogCount["total"] ?? 0) ?>
        </span>
        <span class="badge badge-success" style="font-size: 13px; padding: 7px 12px;">
            In Stock: <?= (int)($totalCatalogCount["avail"] ?? 0) ?> / <?= (int)($totalCatalogCount["total_copies"] ?? 0) ?>
        </span>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?>">
        <span class="alert-icon"><?= ($messageType === 'success') ? '✅' : '⚠️' ?></span>
        <div><?= $message ?></div>
    </div>
<?php endif; ?>

<!-- Add Book Form Card -->
<div class="content-card">
    <div class="card-header">
        <h2><span>➕</span> Add New Book to Collection</h2>
    </div>
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="action_add_book" value="1">
            <div class="form-grid">
                
                <div class="form-group">
                    <label class="form-label">Book Title <span class="required">*</span></label>
                    <input type="text" name="title" class="form-control" placeholder="e.g. Introduction to Algorithms" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Author / Creator</label>
                    <input type="text" name="author" class="form-control" placeholder="e.g. Thomas H. Cormen">
                </div>

                <div class="form-group">
                    <label class="form-label">Subject / Category</label>
                    <input type="text" name="category" class="form-control" placeholder="e.g. Computer Science, AI, Literature">
                </div>

                <div class="form-group">
                    <label class="form-label">Barcode / ISBN (Optional)</label>
                    <input type="text" name="barcode" class="form-control" placeholder="e.g. 9780262033848">
                </div>

                <div class="form-group">
                    <label class="form-label">Total Copies Acquired <span class="required">*</span></label>
                    <input type="number" name="total_copies" class="form-control" min="1" value="1" required>
                    <div class="form-hint">Copies will be immediately available for student checkout</div>
                </div>

            </div>

            <div style="margin-top: 20px;">
                <button type="submit" class="btn btn-primary btn-lg">
                    <span>➕</span> Add Book to Catalog
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Books Catalog Table -->
<div class="content-card">
    <div class="card-header">
        <div>
            <h2><span>📋</span> Library Books Catalog</h2>
            <p style="color: var(--text-muted); font-size: 13px; margin-top: 2px;">
                Complete list of registered book titles with real-time copy availability.
            </p>
        </div>
        <div class="search-box">
            <span class="search-icon">🔍</span>
            <input type="text" class="form-control" placeholder="Search catalog..." data-search-table="booksTable">
        </div>
    </div>

    <div class="table-responsive">
        <table class="custom-table" id="booksTable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Book Title & Author</th>
                    <th>Category</th>
                    <th>Barcode / ISBN</th>
                    <th>Inventory Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($book = $result->fetch_assoc()): ?>
                        <?php 
                            $avail = (int)$book["available_copies"];
                            $total = (int)$book["total_copies"];
                        ?>
                        <tr>
                            <td>#<?= (int)$book["book_id"] ?></td>
                            <td>
                                <div class="table-book-title"><?= htmlspecialchars($book["title"]) ?></div>
                                <div class="table-subtext">by <?= htmlspecialchars($book["author"] ?? "Unknown Author") ?></div>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= htmlspecialchars($book["category"] ?? "General") ?></span>
                            </td>
                            <td>
                                <?= !empty($book["barcode"]) ? "<code>" . htmlspecialchars($book["barcode"]) . "</code>" : "<span style='color: var(--text-muted); font-size: 12px;'>—</span>" ?>
                            </td>
                            <td>
                                <?php if ($avail > 0): ?>
                                    <span class="badge badge-success">
                                        ● In Stock (<?= $avail ?> of <?= $total ?>)
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-danger">
                                        ● Out of Stock (0 of <?= $total ?>)
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 6px; align-items: center;">
                                    <a class="btn btn-sm btn-secondary" href="edit_book.php?id=<?= (int)$book["book_id"] ?>" title="Edit Book">
                                        ✏️ Edit
                                    </a>

                                    <form method="post" action="delete_book.php" onsubmit="return confirm('Are you sure you want to delete this book?');" style="display:inline;">
                                        <input type="hidden" name="id" value="<?= (int)$book["book_id"] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete Book">
                                            🗑️
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr class="empty-row">
                        <td colspan="6" class="empty-state">
                            <div class="empty-state-icon">📚</div>
                            <h4>No Books in Catalog</h4>
                            <p>Get started by adding your first library book using the form above.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "footer.php"; ?>
