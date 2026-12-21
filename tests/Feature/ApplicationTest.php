<?php

it('renders the welcome page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('LMS Master')
        ->assertSee('Ruang belajar Bimbel KTN')
        ->assertDontSee('Laravel');
});

it('exposes the health endpoint', function () {
    $this->get('/up')->assertOk();
});
