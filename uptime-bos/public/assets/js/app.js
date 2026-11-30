document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('canvas[data-config]').forEach((canvas) => {
    const source = document.getElementById(canvas.dataset.config);
    if (!source || typeof Chart === 'undefined') {
      return;
    }
    const spec = JSON.parse(source.textContent || '{}');
    new Chart(canvas, spec);
  });
});
