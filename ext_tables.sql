# Not TCA-driven: a measured value per file, bound to the file by its hash and modification time and invalid as
# soon as the file changes. Read and written by TextContrastRepository only.
CREATE TABLE tx_a11ybydefault_text_contrast (
    uid int unsigned NOT NULL auto_increment,
    file_uid int unsigned NOT NULL DEFAULT '0',
    sha1 varchar(40) NOT NULL DEFAULT '',
    file_mtime int unsigned NOT NULL DEFAULT '0',
    severity varchar(20) NOT NULL DEFAULT '',
    details mediumtext,
    tstamp int unsigned NOT NULL DEFAULT '0',

    PRIMARY KEY (uid),
    UNIQUE KEY file_uid (file_uid)
);
