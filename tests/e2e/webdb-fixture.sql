INSERT INTO web_databases(id,name,creator_id,is_public) VALUES(1,'顧客',1,1),(2,'案件',1,1),(3,'明細',1,1);
INSERT INTO web_database_fields(id,database_id,name,type,relation_database_id) VALUES(1,1,'顧客名','text',NULL),(2,2,'顧客','relation',1),(3,2,'案件名','text',NULL),(4,3,'案件','relation',2),(5,3,'金額','number',NULL);
INSERT INTO web_database_records(id,database_id,creator_id) VALUES(1,1,1),(2,2,1),(3,3,1),(4,3,1),(5,1,1);
INSERT INTO web_database_record_data(record_id,field_id,value) VALUES(1,1,'青空商事'),(2,3,'新規導入'),(3,5,'12000'),(4,5,'8000'),(5,1,'未受注');
INSERT INTO web_database_relations(source_record_id,source_field_id,target_record_id,target_database_id) VALUES(2,2,1,1),(3,4,2,2),(4,4,2,2);
