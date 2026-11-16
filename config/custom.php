<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 强制开启HTTPS
    |--------------------------------------------------------------------------
    */
    'force_https' => env('FORCE_HTTPS', false),

    /*
    |--------------------------------------------------------------------------
    | 多节点时，服务器 ID 标记
    |--------------------------------------------------------------------------
    */
    'server_id' => env('SERVER_ID'),

    /*
    |--------------------------------------------------------------------------
    | 域名配置
    |--------------------------------------------------------------------------
    | 默认域名 default_domain
    | api域名 api_domain
    | 后台域名 backend_domain
    | 租户域名 tenant_domain
    */
    'domains' => [
        'default_domain' => env('DEFAULT_DOMAIN', ''),
        'api_domain' => env('API_DOMAIN', ''),
        'backend_domain' => env('BACKEND_DOMAIN', ''),
        'tenant_domain' => env('TENANT_DOMAIN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | AES 加解密密钥
    |--------------------------------------------------------------------------
    | 用于对称加解密敏感数据（身份证号、银行卡号、手机号等）
    | 生成方式：php -r "echo bin2hex(random_bytes(16));"
    | 注意：修改该值将导致历史密文无法解密
    */
    'aes_key' => env('AES_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Horizon 面板
    |--------------------------------------------------------------------------
    | allow_local: local 环境是否免登录放行 Horizon。默认关闭，仅调试时显式开启。
    */
    'horizon' => [
        'allow_local' => env('HORIZON_ALLOW_LOCAL', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | 商城配置
    |--------------------------------------------------------------------------
    */
    'mall' => [
        'order_expired_minutes' => env('MALL_ORDER_EXPIRED_MINUTES', 30),

        // 自提订单超过 N 天未核销自动发起退款，0 表示关闭
        'pickup_expired_days' => env('MALL_PICKUP_EXPIRED_DAYS', 7),

        // 发货后 N 天未签收自动确认收货
        'auto_sign_days' => env('MALL_AUTO_SIGN_DAYS', 7),

        // 极速退款：未发货订单的仅退款申请后自动原路退回
        // 店铺开关控制是否启用，这里的金额与次数是平台兜底上限（0 表示不限制）
        'express_refund' => [
            'enabled' => env('MALL_EXPRESS_REFUND_ENABLED', true),
            'max_amount' => env('MALL_EXPRESS_REFUND_MAX_AMOUNT', 500),
            'daily_limit' => env('MALL_EXPRESS_REFUND_DAILY_LIMIT', 5),
        ],

        // 推荐商品（GET /api/mall/products/recommends）
        'recommend' => [
            // 候选上限：按手动排序预取的最大条数（随机抽样的来源范围）
            'candidate_cap' => 500,
            // 候选池大小：每次请求从 candidate_cap 范围内随机抽取的评分条数
            'candidate_pool' => 200,
            // Top 带宽度：从分数前 random_band × limit 名中随机挑选（越大结果变化越多）
            'random_band' => 3,
            // 评分权重：热度 + 新鲜度 + 个性化
            'weight' => [
                'popularity' => 0.5,
                'freshness' => 0.3,
                'personal' => 0.2,
            ],
            // 新鲜度衰减周期（天）：上架 N 天后新鲜度分衰减至 ~37%
            'freshness_days' => 7,
            'personal_days' => 90,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | 初始平台管理员
    |--------------------------------------------------------------------------
    | 仅用于首次部署：显式配置用户名/密码后执行 `php artisan db:seed`。
    | 不配置则不创建，避免默认弱口令进入生产。
    */
    'bootstrap_admin' => [
        'username' => env('ADMIN_USERNAME'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | 提现配置
    |--------------------------------------------------------------------------
    | fee_rate: 手续费率（百分比，如 0.6 表示 0.6%），默认 0 即不提现收费
    | min_fee: 单笔最低手续费（元）
    */
    'finance' => [
        'withdraw' => [
            'fee_rate' => env('WITHDRAW_FEE_RATE', 0),
            'min_fee' => env('WITHDRAW_MIN_FEE', 0),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | 分页配置
    |--------------------------------------------------------------------------
    | default_per_page: 默认每页数量
    | max_per_page: 最大每页数量
    */
    'pagination' => [
        'default_per_page' => env('PAGINATION_DEFAULT_PER_PAGE', 15),
        'max_per_page' => env('PAGINATION_MAX_PER_PAGE', 50),
    ],

    /*
    |--------------------------------------------------------------------------
    | 频率限制配置
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'api' => env('RATE_LIMIT_API', 60),              // 每用户(已登录)或每 IP
        'upload' => env('RATE_LIMIT_UPLOAD', 10),        // 每用户(已登录)或每 IP
        'login' => env('RATE_LIMIT_LOGIN', 5),           // 每 IP+账号
        'login_ip' => env('RATE_LIMIT_LOGIN_IP', 20),    // 每 IP(登录接口总上限)
        'sms' => env('RATE_LIMIT_SMS', 2),               // 每 IP+手机号
        'sms_ip' => env('RATE_LIMIT_SMS_IP', 20),        // 每 IP(短信接口总上限)
        'register' => env('RATE_LIMIT_REGISTER', 3),     // 每 IP
        'tenant' => env('RATE_LIMIT_TENANT', 60),        // 每 app_key
        'redpack_claim' => env('RATE_LIMIT_REDPACK_CLAIM', 10), // 红包领取：每用户/IP
        'content_comment' => env('RATE_LIMIT_CONTENT_COMMENT', 5), // 评论发表：每用户/IP+内容
    ],

    /*
    |--------------------------------------------------------------------------
    | 上传限制
    |--------------------------------------------------------------------------
    */
    'uploads' => [
        'max_size' => env('UPLOAD_MAX_FILE_SIZE', 5120), // 单文件上限（KB）
    ],
];
