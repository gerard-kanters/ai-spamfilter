(function () {
    var guard = window.aiSpamfilterGuard;
    var selector = 'form[action*="wp-comments-post.php"], form[action*="wp-login.php"], #loginform, #registerform, form.woocommerce-form-register';

    function sign(form) {
        if (form.querySelector('input[name="' + guard[0] + '"]')) {
            return;
        }
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = guard[0];
        input.value = guard[1];
        form.appendChild(input);
    }

    function signAll() {
        document.querySelectorAll(selector).forEach(sign);
    }

    signAll();
    document.addEventListener('DOMContentLoaded', signAll);
    // Formulieren die later op de pagina komen.
    document.addEventListener('focusin', function (event) {
        var form = event.target.closest ? event.target.closest(selector) : null;
        if (form) {
            sign(form);
        }
    });
})();
