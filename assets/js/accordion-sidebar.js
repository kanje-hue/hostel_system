/* ============================================================
   ACCORDION SIDEBAR — interactive behavior
   • Parent = toggle only (no navigation)
   • Exclusive mode: only one parent open at a time
   • Clicking a child = real navigation
   • Active state on child persists when its parent stays open
   ============================================================ */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var sidebar = document.querySelector('.as-sidebar');
        if (!sidebar) return;

        // Find every parent nav item (has a nested .as-children)
        var parents = sidebar.querySelectorAll('.as-nav-item > .as-row.as-parent');

        parents.forEach(function (row) {
            row.addEventListener('click', function (e) {
                // Parent row should not navigate
                e.preventDefault();

                var item = row.parentElement;
                var isOpen = item.classList.contains('as-expanded');

                if (isOpen) {
                    // Collapse this one
                    item.classList.remove('as-expanded');
                    row.classList.remove('as-open');
                } else {
                    // Exclusive mode: collapse all others first
                    sidebar.querySelectorAll('.as-nav-item.as-expanded').forEach(function (other) {
                        if (other !== item) {
                            other.classList.remove('as-expanded');
                            var otherRow = other.querySelector(':scope > .as-row');
                            if (otherRow) otherRow.classList.remove('as-open');
                        }
                    });
                    // Expand this one
                    item.classList.add('as-expanded');
                    row.classList.add('as-open');
                }
            });

            // Keyboard accessibility
            row.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    row.click();
                }
            });
        });

        // Fix any A-tag children so the browser doesn't try to jump
        sidebar.querySelectorAll('.as-children .as-row').forEach(function (a) {
            // Real links — they should navigate normally
            // Nothing to do here; this loop is a placeholder
            // for future deep-link behavior.
        });
    });
})();
