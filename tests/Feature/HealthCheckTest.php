<?php

it('reports that the app is up', function () {
    $this->get('/up')->assertOk();
});
