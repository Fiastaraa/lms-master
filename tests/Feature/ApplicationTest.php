<?php

it('renders the welcome page', function () {
    $this->get('/')->assertOk();
});

it('exposes the health endpoint', function () {
    $this->get('/up')->assertOk();
});
