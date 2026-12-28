-- Web and queue credentials do not own schema history or policy definitions.
REVOKE INSERT, UPDATE, DELETE ON migrations, pack_versions, component_definitions,
    component_fields, field_options FROM ww_runtime;
REVOKE ALL ON legacy_runs, legacy_checkpoints, legacy_children, legacy_issues,
    legacy_origins, legacy_suppressions, publication_admissions FROM ww_runtime;
REVOKE ALL ON publication_inputs FROM ww_runtime;
GRANT SELECT ON publication_inputs TO ww_runtime;
-- The erase trigger records a suppression if an imported row is removed.
GRANT INSERT ON legacy_suppressions TO ww_runtime;
