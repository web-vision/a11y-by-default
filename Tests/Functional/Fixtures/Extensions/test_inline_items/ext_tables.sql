CREATE TABLE tt_content (
    tx_testinlineitems_items int(11) unsigned DEFAULT '0' NOT NULL,
    tx_testinlineitems_nested int(11) unsigned DEFAULT '0' NOT NULL,
    tx_testinlineitems_parent int(11) unsigned DEFAULT '0' NOT NULL
);

CREATE TABLE tx_testinlineitems_item (
    tt_content int(11) unsigned DEFAULT '0' NOT NULL,
    header varchar(255) DEFAULT '' NOT NULL,
    image int(11) unsigned DEFAULT '0' NOT NULL
);
