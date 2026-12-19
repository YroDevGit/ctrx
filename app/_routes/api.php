<?php
use Classes\Router;

Router::group(
    makeRoute(method:"get", controller:"admin/add"),
    makeRoute(method:"get", controller:"user/add", as:"user/{id}/{dept}"),
);

