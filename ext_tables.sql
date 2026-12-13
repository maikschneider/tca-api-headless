CREATE TABLE tx_tcaapiheadless_form_interaction (
	uid int unsigned NOT NULL auto_increment,
	handle varchar(64) DEFAULT '' NOT NULL,
	form int unsigned DEFAULT 0 NOT NULL,
	site varchar(255) DEFAULT '' NOT NULL,
	language int DEFAULT 0 NOT NULL,
	definition varchar(64) DEFAULT '' NOT NULL,
	revision int unsigned DEFAULT 0 NOT NULL,
	status varchar(16) DEFAULT '' NOT NULL,
	form_state mediumtext,
	honeypot varchar(64) DEFAULT '' NOT NULL,
	http_status int DEFAULT 0 NOT NULL,
	response mediumtext,
	request_id varchar(128) DEFAULT '' NOT NULL,
	fingerprint varchar(64) DEFAULT '' NOT NULL,
	owner varchar(64) DEFAULT '' NOT NULL,
	lease_until int DEFAULT 0 NOT NULL,
	deadline int DEFAULT 0 NOT NULL,
	beats int DEFAULT 0 NOT NULL,
	effects text,
	upload_seed varchar(64) DEFAULT '' NOT NULL,
	quarantine varchar(255) DEFAULT '' NOT NULL,
	uploads text,
	upload_count int unsigned DEFAULT 0 NOT NULL,
	expires int DEFAULT 0 NOT NULL,
	created int DEFAULT 0 NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY handle (handle),
	KEY status_lease (status, lease_until),
	KEY expires (expires)
);

CREATE TABLE tx_tcaapiheadless_form_attempt (
	uid int unsigned NOT NULL auto_increment,
	interaction int unsigned DEFAULT 0 NOT NULL,
	request_id varchar(128) DEFAULT '' NOT NULL,
	fingerprint varchar(64) DEFAULT '' NOT NULL,
	http_status int DEFAULT 0 NOT NULL,
	response mediumtext,
	created int DEFAULT 0 NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY attempt (interaction, request_id)
);
