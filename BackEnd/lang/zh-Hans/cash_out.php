<?php

// Simplified Chinese (Malaysia); validation includes Laravel English fallback keys.
return [
    'how_to_pay_ewallet' => 'Maybank → 转账 → 电子钱包 → :provider → 手机号码 :account。',
    'how_to_pay_maybank' => 'Maybank → 转账 → Maybank 账户（同银行） → 账号 :account。',
    'how_to_pay_other_bank' => 'Maybank → 转账 → 其他银行（DuitNow / 即时） → :provider → 账号 :account。',
    'mail_paid_subject' => 'Ultra RVM：提现申请 #:id 已付款',
    'mail_rejected_subject' => 'Ultra RVM：提现申请 #:id 已拒绝',
    'mail_failed_subject' => 'Ultra RVM：提现申请 #:id 失败',
    'mail_paid_body' => '您的提现已付款。',
    'mail_rejected_body' => '您的提现申请已被拒绝。',
    'mail_failed_body' => '您的提现无法完成。',
    'mail_request' => '提现',
    'mail_reference' => '付款参考号',
    'mail_reason' => '原因',
    'mail_refunded' => '已将 :points 积分退回您的余额。',
    'reason_not_registered' => '收款账户尚未注册。',
    'reason_name_mismatch' => '账户姓名不符。',
];
