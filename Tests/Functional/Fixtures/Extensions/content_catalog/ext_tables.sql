CREATE TABLE tt_content (
	tx_contentcatalog_tags varchar(255) DEFAULT '' NOT NULL,
	tx_contentcatalog_internal varchar(255) DEFAULT '' NOT NULL,
	tx_contentcatalog_categories int(11) unsigned DEFAULT '0' NOT NULL,
	tx_contentcatalog_items int(11) unsigned DEFAULT '0' NOT NULL
);

CREATE TABLE tx_contentcatalog_item (
	parentid int(11) unsigned DEFAULT '0' NOT NULL,
	title varchar(255) DEFAULT '' NOT NULL,
	bodytext text
);
