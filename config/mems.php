<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Chế độ Demo (hiển thị bảng chọn nhanh tài khoản demo ở trang đăng nhập)
    |--------------------------------------------------------------------------
    */
    'demo_mode' => filter_var(env('MEMS_DEMO_MODE', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Giới hạn số lần đăng nhập sai tối đa theo địa chỉ IP trong 1 phút
    |--------------------------------------------------------------------------
    */
    'login_ip_rate_limit' => (int) env('MEMS_LOGIN_IP_RATE_LIMIT', 20),
];
