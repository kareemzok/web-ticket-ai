(() => {
    const description = document.getElementById('ticket-description');
    const counter = document.getElementById('description-count');

    if (!description || !counter) {
        return;
    }

    const updateCount = () => {
        const count = description.value.length;
        counter.textContent = `${count} characters`;
    };

    description.addEventListener('input', updateCount);
    updateCount();
})();

