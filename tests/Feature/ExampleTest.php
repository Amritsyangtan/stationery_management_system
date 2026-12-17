<?php

test('home page redirects to the admin panel', function () {
    $this->get('/')->assertRedirect('/admin');
});

test('guest cannot open print pages', function () {
    $this->get('/print/sale/1/a4')->assertRedirect();
});
