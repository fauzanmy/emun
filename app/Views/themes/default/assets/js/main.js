// public/dashboard/js/dashboard.js

document.addEventListener('DOMContentLoaded', () => {
    const menuToggle = document.getElementById('menuToggle');

    if (!menuToggle) {
        return;
    }

    menuToggle.addEventListener('click', () => {
        const menuItems = document.querySelectorAll('.menu-item');

        menuItems.forEach((item) => {
            item.classList.toggle('hidden');
        });
    });
});