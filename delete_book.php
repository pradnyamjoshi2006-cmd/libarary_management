<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: index.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: books.php");
    exit;
}

$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: books.php");
    exit;
}

// Check whether this book has any issue records
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM issued_books
     WHERE book_id = ?"
);

$stmt->bind_param("i", $id);
$stmt->execute();

$count = $stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

if ($count > 0) {
    header("Location: books.php?error=has_issues");
    exit;
}

// Delete the book
$stmt = $conn->prepare(
    "DELETE FROM books WHERE book_id = ?"
);

$stmt->bind_param("i", $id);
$stmt->execute();

$deleted = $stmt->affected_rows;
$stmt->close();

if ($deleted > 0) {
    header("Location: books.php?deleted=1");
} else {
    header("Location: books.php?error=not_found");
}

exit;
?>