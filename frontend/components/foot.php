<?php if (is_file(ROOT . '/frontend/js/vendor/gsap.min.js')): ?><script src="<?= base_url('frontend/js/vendor/gsap.min.js') ?>?v=3.15.1"></script><?php endif ?>
<script src="<?= base_url('frontend/js/app.js') ?>?v=<?= filemtime(ROOT . '/frontend/js/app.js') ?>"></script>
</body>
</html>
