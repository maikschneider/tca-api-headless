CREATE TABLE tx_formsfixture_submission (
	uid int unsigned NOT NULL auto_increment,
	pid int unsigned DEFAULT 0 NOT NULL,
	name varchar(255) DEFAULT '' NOT NULL,
	email varchar(255) DEFAULT '' NOT NULL,
	topic varchar(255) DEFAULT '' NOT NULL,
	message text,

	PRIMARY KEY (uid)
);
