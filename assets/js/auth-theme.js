// ============================================
// AUTH THEME TOGGLE - Light/Dark Mode
// ============================================

(function() {
    'use strict';

    // Check for saved theme preference
    const savedTheme = localStorage.getItem('auth_theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    
    // Set initial theme
    if (savedTheme === 'dark' || (!savedTheme && prefersDark)) {
        document.body.classList.add('dark-mode');
    } else {
        document.body.classList.remove('dark-mode');
    }

    // Create theme toggle button
    function createThemeToggle() {
        const wrapper = document.createElement('div');
        wrapper.className = 'theme-toggle-wrapper';
        wrapper.innerHTML = `
            <i class="fas fa-sun"></i>
            <button class="toggle-switch" id="themeToggle" aria-label="Toggle theme">
                <span class="toggle-dot"></span>
            </button>
            <i class="fas fa-moon"></i>
            <span class="toggle-label">${document.body.classList.contains('dark-mode') ? 'Dark' : 'Light'}</span>
        `;
        document.body.appendChild(wrapper);

        // Toggle functionality
        const toggleBtn = document.getElementById('themeToggle');
        const label = wrapper.querySelector('.toggle-label');

        toggleBtn.addEventListener('click', function() {
            const isDark = document.body.classList.toggle('dark-mode');
            localStorage.setItem('auth_theme', isDark ? 'dark' : 'light');
            label.textContent = isDark ? 'Dark' : 'Light';
            
            // Update sun/moon icon colors
            const sunIcon = wrapper.querySelector('.fa-sun');
            const moonIcon = wrapper.querySelector('.fa-moon');
            if (isDark) {
                sunIcon.style.color = '#FFC872';
                moonIcon.style.color = '#C957BC';
            } else {
                sunIcon.style.color = '#FFC872';
                moonIcon.style.color = '#C957BC';
            }
        });
    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', createThemeToggle);
    } else {
        createThemeToggle();
    }

})();
