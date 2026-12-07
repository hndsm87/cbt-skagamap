import renderMathInElement from 'katex/dist/contrib/auto-render.mjs';

window.renderCbtMath = function renderCbtMath(root = document.body) {
    if (!root) {
        return;
    }

    renderMathInElement(root, {
        delimiters: [
            { left: '$$', right: '$$', display: true },
            { left: '$', right: '$', display: false },
            { left: '\\[', right: '\\]', display: true },
            { left: '\\(', right: '\\)', display: false },
        ],
        throwOnError: false,
    });
};

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.math-content').forEach((element) => {
        window.renderCbtMath(element);
    });
});
