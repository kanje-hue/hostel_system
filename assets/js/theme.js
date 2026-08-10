/**
 * THEME TOGGLE FUNCTIONALITY - Light Mode (GrowSync) / Dark Mode
 * Saves user preference in localStorage
 */

// Check for saved theme preference
const savedTheme = localStorage.getItem('theme');
if (savedTheme) {
    document.documentElement.setAttribute('data-theme', savedTheme);
    updateToggleIcon(savedTheme);
} else {
    // Default to light mode (GrowSync design)
    document.documentElement.setAttribute('data-theme', 'light');
    updateToggleIcon('light');
}

function toggleTheme() {
    const currentTheme = document.documentElement.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    
    document.documentElement.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    updateToggleIcon(newTheme);
}

function updateToggleIcon(theme) {
    const toggleIcon = document.getElementById('theme-icon');
    const toggleText = document.getElementById('theme-text');
    
    if (toggleIcon && toggleText) {
        if (theme === 'dark') {
            toggleIcon.className = 'fas fa-sun';
            toggleText.textContent = 'Dark Mode';
        } else {
            toggleIcon.className = 'fas fa-moon';
            toggleText.textContent = 'Light Mode';
        }
    }
}

// Apply theme to all elements when page loads
document.addEventListener('DOMContentLoaded', function() {
    const theme = document.documentElement.getAttribute('data-theme');
    updateToggleIcon(theme);
});