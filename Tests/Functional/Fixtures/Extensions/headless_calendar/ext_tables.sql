CREATE TABLE tt_content (
	tx_headlesscalendar_events text
);

CREATE TABLE tx_headlesscalendar_event (
	title varchar(255) DEFAULT '' NOT NULL,
	slug varchar(2048),
	description text,
	link varchar(1024) DEFAULT '' NOT NULL,
	location text
);

CREATE TABLE tx_headlesscalendar_location (
	title varchar(255) DEFAULT '' NOT NULL
);
