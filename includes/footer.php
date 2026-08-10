        </main>
    </div><!-- /main-content -->
</div><!-- /dashboard-shell -->

<script src="/hostel_system/assets/js/theme.js"></script>
<script>
// Update badge counts via AJAX
function updateBadges() {
    <?php if(isset($_SESSION['role']) && $_SESSION['role'] == 'matron'): ?>
    fetch('/hostel_system/api/get_critical_count.php')
        .then(r => r.json())
        .then(data => {
            let el = document.getElementById('criticalCount');
            if(el) el.textContent = data.count || 0;
        })
        .catch(() => {});
    <?php elseif(isset($_SESSION['role']) && $_SESSION['role'] == 'patron'): ?>
    fetch('/hostel_system/api/get_pending_leaves_count.php')
        .then(r => r.json())
        .then(data => {
            let el = document.getElementById('pendingCount');
            if(el) el.textContent = data.count || 0;
        })
        .catch(() => {});
    <?php endif; ?>
}

// Run once and then every 30 seconds
if(typeof updateBadges === 'function') {
    updateBadges();
    setInterval(updateBadges, 30000);
}
</script>

</body>
</html>