UPDATE public_author_profiles AS profile
JOIN (
    SELECT 1300 AS author_id,
        'b72f9bde80567a297ff83641071195491ce6288a8bae8e83e74810a35ccab2ff' AS portrait_sha256,
        'https://commons.wikimedia.org/wiki/User:Ocoudis' AS supplementary_url,
        'Ocoudis photographer profile' AS supplementary_label
    UNION ALL
    SELECT 1620,
        '066b3d33289333ed39e1c158714def8cbbacfb6611f722edc5b0f4463d6b820d',
        'https://members.parliament.uk/member/163/portrait',
        'UK Parliament official portrait'
    UNION ALL
    SELECT 1297,
        '29a95a1adf7b2b14a008a5638f9438fd9abbd6b13db93ac8a3e8ea109ad8200d',
        'https://up.edu.ph/a-conversation-with-mr-c-national-artist/',
        'University of the Philippines profile'
) AS reviewed
    ON reviewed.author_id = profile.author_id
    AND CAST(reviewed.portrait_sha256 AS BINARY) = CAST(profile.portrait_file_sha256 AS BINARY)
SET profile.portrait_evidence = JSON_SET(
    profile.portrait_evidence, '$.parent_reproduction_label', reviewed.supplementary_label
)
WHERE profile.country_code = 'PH'
    AND CAST(JSON_UNQUOTE(JSON_EXTRACT(profile.portrait_evidence, '$.parent_reproduction_url')) AS BINARY)
        = CAST(reviewed.supplementary_url AS BINARY)
    AND JSON_CONTAINS_PATH(profile.portrait_evidence, 'one', '$.parent_reproduction_label') = 0;
