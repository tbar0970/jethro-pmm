<?php

/**
 * Emailer::smtpDsn(): how SMTP_* settings become a Symfony Mailer DSN.
 */

namespace Test\EmailerSmtpDsn;

use function Test\{test, assert_eq};

require_once __DIR__ . '/../../include/emailer.class.php';

test('empty SMTP_ENCRYPTION sends without TLS, even when the server offers STARTTLS', function () {
	assert_eq(\Emailer::smtpDsn('localhost', 25, ''), 'smtp://localhost:25?auto_tls=false');
});

test("'tls' keeps STARTTLS", function () {
	assert_eq(\Emailer::smtpDsn('mail.example.org', '587', 'tls', 'jethro', 'secret'),
		'smtp://jethro:secret@mail.example.org:587');
});

test("'ssl' connects with implicit TLS", function () {
	assert_eq(\Emailer::smtpDsn('mail.example.org', 465, 'ssl', 'jethro'),
		'smtps://jethro@mail.example.org:465');
});
