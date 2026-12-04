document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      if (!window.confirm(el.getAttribute('data-confirm'))) {
        ev.preventDefault();
      }
    });
  });

  document.querySelectorAll('.payment-option input[type="radio"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      document.querySelectorAll('.payment-option').forEach(function (o) { o.classList.remove('active'); });
      if (radio.checked && radio.closest('.payment-option')) {
        radio.closest('.payment-option').classList.add('active');
      }
    });
    if (radio.checked && radio.closest('.payment-option')) {
      radio.closest('.payment-option').classList.add('active');
    }
  });

  document.querySelectorAll('[data-image-preview]').forEach(function (input) {
    input.addEventListener('change', function () {
      const target = document.querySelector(input.getAttribute('data-image-preview'));
      if (target && input.files && input.files[0]) {
        target.src = URL.createObjectURL(input.files[0]);
        target.classList.remove('d-none');
      }
    });
  });

  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      const isPwd = input.type === 'password';
      input.type = isPwd ? 'text' : 'password';
      btn.innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });
  });

  document.querySelectorAll('.alert').forEach(function (alert) {
    window.setTimeout(function () {
      if (window.bootstrap && bootstrap.Alert) {
        bootstrap.Alert.getOrCreateInstance(alert).close();
      }
    }, 7000);
  });

  document.querySelectorAll('.qty-minus, .qty-plus').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const targetId = btn.getAttribute('data-target');
      const input = document.getElementById(targetId);
      if (!input) return;
      let value = parseInt(input.value || '1', 10);
      if (btn.classList.contains('qty-plus')) value += 1;
      else value = Math.max(1, value - 1);
      input.value = value;
    });
  });
});
