ALTER TABLE quote_rights_decisions MODIFY use_code
    ENUM('diary_offline_pack','diary_share_card','public_web_display','public_web_copy','public_web_share_card') NOT NULL;
