<?php

test('the home page shows the public complaint form', function () {
    $this->get('/')->assertOk()->assertSee('Buat aduan');
});
