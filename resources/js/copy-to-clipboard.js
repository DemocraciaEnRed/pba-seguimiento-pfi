function copyText(text) {
  if (navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(text);
  }

  // Fallback for plain HTTP, where the Clipboard API is unavailable.
  const helper = document.createElement('textarea');
  helper.value = text;
  helper.setAttribute('readonly', '');
  helper.style.position = 'fixed';
  helper.style.opacity = '0';
  document.body.appendChild(helper);
  helper.select();
  const copied = document.execCommand('copy');
  helper.remove();

  return copied ? Promise.resolve() : Promise.reject(new Error('copy failed'));
}

document.addEventListener('click', (event) => {
  const button = event.target instanceof Element ? event.target.closest('[data-copy-target]') : null;
  const source = button ? document.querySelector(button.dataset.copyTarget) : null;

  if (!source) {
    return;
  }

  const label = button.querySelector('span') || button;
  const original = label.textContent;

  copyText(source.value ?? source.textContent).then(() => {
    label.textContent = button.dataset.copiedLabel || 'Copiado';
    setTimeout(() => { label.textContent = original; }, 2000);
  }).catch(() => {
    source.select?.();
  });
});
