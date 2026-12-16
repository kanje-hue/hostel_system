// ============================================
// BACK/FORWARD NAVIGATION GUARD
// 1. Disables browser bfcache for this page
// 2. If bfcache IS used anyway (back/forward restored),
//    forces a logout call + redirect to the correct login.
// ============================================
(function () {
    // Detect which portal this page belongs to, from the URL path
    var path = window.location.pathname;
    var portal = 'student';

    if (path.indexOf('/hostel_system/admin/')   !== -1) portal = 'admin';
    else if (path.indexOf('/hostel_system/matron/')  !== -1) portal = 'matron';
    else if (path.indexOf('/hostel_system/patron/')  !== -1) portal = 'patron';
    else if (path.indexOf('/hostel_system/student/') !== -1) portal = 'student';

    // ─── 1. NUCLEAR OPTION: disable bfcache ───
    // Merely registering an 'unload' listener opts this page OUT of bfcache
    // in Chrome, Firefox, and Safari. Every Back/Forward becomes a fresh
    // request to the server, which will redirect based on session state.
    window.addEventListener('unload', function () { /* intentionally empty */ });

    // ─── 2. SAFETY NET: catch any bfcache restoration anyway ───
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            // bfcache was used — kill session for this portal, go to its login
            window.location.replace(
                '/hostel_system/logout.php?from=back&portal=' + portal
            );
        }
    });
})();
