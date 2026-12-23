-- Describe the shared YouTube/Vimeo consent without overwriting existing terms.
UPDATE content_blocks b
JOIN pages p ON p.id = b.page_id
SET b.content = CONCAT(b.content, '<p>Volbou „Povolit přehrávání všech videí“ nebo povolením externích videí v nastavení cookies souhlasíte s načítáním videí z YouTube (Google) i Vimeo včetně používání cookies a obdobných technologií obou služeb. Při načtení přehrávače předáváte poskytovateli IP adresu a údaje o zařízení. Souhlas můžete kdykoli odvolat v nastavení cookies.</p>')
WHERE TRIM(BOTH '/' FROM p.url_path) = 'podminky-uziti'
  AND b.block_key = 'rule_2'
  AND LOCATE('Povolit přehrávání všech videí', b.content) = 0;
