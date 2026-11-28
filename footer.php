</main>

<footer class="app-footer">
    <div style="max-width: 1380px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div>
            <strong>LibriFlow Management System</strong> • Professional Library & Automated Gmail Notification Engine
        </div>
        <div>
            Version 2.5 • Developed for Institutional Libraries © <?= date('Y') ?>
        </div>
    </div>
</footer>

<script>
// Mobile Navigation Toggle
document.addEventListener('DOMContentLoaded', function() {
    const navToggle = document.getElementById('navToggle');
    const navLinks = document.getElementById('navLinks');
    if (navToggle && navLinks) {
        navToggle.addEventListener('click', function() {
            navLinks.classList.toggle('mobile-open');
        });
    }

    // Instant Real-Time Table Search
    document.querySelectorAll('[data-search-table]').forEach(function(input) {
        const targetTableId = input.getAttribute('data-search-table');
        const table = document.getElementById(targetTableId);
        if (!table) return;

        input.addEventListener('input', function() {
            const query = this.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr');
            let visibleCount = 0;

            rows.forEach(function(row) {
                // If it's an empty state row, skip
                if (row.classList.contains('empty-row')) return;

                const text = row.textContent.toLowerCase();
                if (text.includes(query)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            // Handle empty state message if no rows match
            let noMatchRow = table.querySelector('.no-search-match-row');
            if (visibleCount === 0 && query !== '') {
                if (!noMatchRow) {
                    const colCount = table.querySelectorAll('thead th').length || 6;
                    noMatchRow = document.createElement('tr');
                    noMatchRow.className = 'no-search-match-row';
                    noMatchRow.innerHTML = `<td colspan="${colCount}" class="empty-state">
                        <div class="empty-state-icon">🔍</div>
                        <h4>No matching records found</h4>
                        <p>No results found for "<strong>${escapeHtml(query)}</strong>". Try checking for spelling errors or clearing your search.</p>
                    </td>`;
                    table.querySelector('tbody').appendChild(noMatchRow);
                } else {
                    noMatchRow.style.display = '';
                    noMatchRow.querySelector('strong').textContent = query;
                }
            } else if (noMatchRow) {
                noMatchRow.style.display = 'none';
            }
        });
    });

    // Tab Switcher
    document.querySelectorAll('.tab-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const targetId = this.getAttribute('data-tab');
            const container = this.closest('.tabs-wrapper') || document;

            container.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            container.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));

            this.classList.add('active');
            const targetPane = document.getElementById(targetId);
            if (targetPane) {
                targetPane.classList.add('active');
            }
        });
    });
});

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
</script>

</body>
</html>
