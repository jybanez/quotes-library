<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($heading) ?></title>
    <style>
        @media screen and (max-width: 480px) {
            .email-padding { padding: 22px 18px !important; }
            .email-fact { display: block !important; width: auto !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#f7f4fa;color:#211935;font-family:Arial,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f7f4fa">
    <tr><td align="center" style="padding:20px 12px">
        <!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
            style="max-width:600px;background:#fff;border:1px solid #e4dcee;border-top:5px solid #4e2ca5">
            <tr><td class="email-padding" style="padding:26px 28px">
                <table role="presentation" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="padding-right:9px"><img src="<?= $escape($origin) ?>/assets/quotation/quotation-app-icon-180.png"
                            alt="" width="30" height="30" style="display:block;border:0;border-radius:7px"></td>
                        <td style="color:#4e2ca5;font-size:15px;font-weight:bold">Quotes Library</td>
                    </tr>
                </table>
                <h1 style="margin:22px 0 8px;font-size:25px;line-height:1.24;color:#211935;overflow-wrap:anywhere"><?= $escape($heading) ?></h1>
                <p style="margin:0;font-size:15px;line-height:1.55;color:#514661;overflow-wrap:anywhere"><?= nl2br($escape($body), false) ?></p>
                <?php if ($facts !== []): ?>
                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                        style="margin-top:16px;background:#efe8fb;border-radius:8px">
                        <?php foreach (array_chunk($facts, 2, true) as $row): ?>
                        <tr>
                            <?php foreach ($row as $label => $value): ?>
                                <td class="email-fact" valign="top" style="width:50%;padding:10px 12px;font-size:14px;line-height:1.4;color:#211935">
                                    <div style="font-size:12px;font-weight:bold;color:#514661"><?= $escape($label) ?></div>
                                    <strong><?= $escape((string) $value) ?></strong>
                                </td>
                            <?php endforeach ?>
                        </tr>
                        <?php endforeach ?>
                    </table>
                <?php endif ?>
                <?php if ($actionUrl !== null): ?>
                    <table role="presentation" cellspacing="0" cellpadding="0" style="margin-top:16px">
                        <tr><td bgcolor="#4e2ca5" style="border-radius:6px">
                            <a href="<?= $escape($actionUrl) ?>" style="display:inline-block;border:1px solid #4e2ca5;padding:12px 16px;color:#fff;font-size:14px;font-weight:bold;text-decoration:none"><?= $escape($action['label']) ?></a>
                        </td></tr>
                    </table>
                <?php endif ?>
                <p style="margin:20px 0 0;border-top:1px solid #e4dcee;padding-top:12px;font-size:12px;line-height:1.5;color:#514661">
                    <?php if ($replyTo !== ''): ?>
                        Questions? <a href="mailto:<?= $escape($replyTo) ?>" style="color:#4e2ca5">Contact support</a>.
                    <?php else: ?>
                        <a href="<?= $escape($origin) ?>" style="color:#4e2ca5">Quotes Library website</a>
                    <?php endif ?>
                </p>
            </td></tr>
        </table>
        <!--[if mso]></td></tr></table><![endif]-->
    </td></tr>
</table>
</body>
</html>
