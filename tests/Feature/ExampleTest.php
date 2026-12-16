<?php

test('tamu diarahkan ke halaman login dari beranda', function () {
    $this->get('/')->assertRedirect(route('login'));
});
