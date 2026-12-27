-- Results of lean-media: one row for each file, content and request; see Tollwerk\TwBase\Media\MediaRepository
CREATE TABLE tx_twbase_media (
    uid int(11) unsigned NOT NULL auto_increment,
    file int(11) unsigned DEFAULT '0' NOT NULL,
    sha1 varchar(40) DEFAULT '' NOT NULL,
    request varchar(64) DEFAULT '' NOT NULL,
    spec text,
    state varchar(16) DEFAULT '' NOT NULL,
    job varchar(64) DEFAULT '' NOT NULL,
    sha256 varchar(64) DEFAULT '' NOT NULL,
    recipe varchar(64) DEFAULT '' NOT NULL,
    result mediumtext,
    error text,
    attempts int(11) unsigned DEFAULT '0' NOT NULL,
    tstamp int(11) unsigned DEFAULT '0' NOT NULL,
    PRIMARY KEY (uid),
    UNIQUE KEY medium (file, sha1, request),
    KEY state (state, tstamp),
    KEY folder (sha256, recipe)
);

-- Pages whose media the crawler checks; see Tollwerk\TwBase\Media\Page\PageRegister
CREATE TABLE tx_twbase_media_page (
    uid int(11) unsigned NOT NULL auto_increment,
    hash varchar(40) DEFAULT '' NOT NULL,
    url text,
    state varchar(16) DEFAULT '' NOT NULL,
    version varchar(40) DEFAULT '' NOT NULL,
    revision int(11) unsigned DEFAULT '0' NOT NULL,
    checked int(11) unsigned DEFAULT '0' NOT NULL,
    PRIMARY KEY (uid),
    UNIQUE KEY hash (hash),
    KEY state (state, version)
);

-- Cache tags of these pages, by which a change finds them
CREATE TABLE tx_twbase_media_page_tag (
    page int(11) unsigned DEFAULT '0' NOT NULL,
    tag varchar(250) DEFAULT '' NOT NULL,
    KEY page (page),
    KEY tag (tag)
);

-- Text tracks and transcripts of a video or an audio; TYPO3 adds the other columns from the TCA
CREATE TABLE tx_twbase_track (
    parent int(11) unsigned DEFAULT '0' NOT NULL,
    KEY parent (parent)
);
