<?php

test('guests land on the public complaint form', function () {
    $this->get('/')->assertRedirect('/aduan');
});
