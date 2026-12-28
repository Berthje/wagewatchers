-- Web and queue credentials do not own schema history or policy definitions.
REVOKE INSERT, UPDATE, DELETE ON migrations, pack_versions, component_definitions,
    component_fields, field_options FROM ww_runtime;
REVOKE ALL ON legacy_runs, legacy_checkpoints, legacy_children, legacy_issues,
    legacy_origins, legacy_suppressions, publication_admissions FROM ww_runtime;
REVOKE ALL ON publication_inputs FROM ww_runtime;
GRANT SELECT ON publication_inputs TO ww_runtime;
-- Only the offline, owner-verified import may add a classification.
REVOKE ALL ON profile_classifications FROM ww_runtime;
GRANT SELECT ON profile_classifications TO ww_runtime;
-- Explicit runtime access for the current-revision trigger, voluntary workweek inputs and batch barrier.
GRANT SELECT, INSERT, UPDATE, DELETE ON package_post_eligibility, package_posts, employee_telework,
    publication_bands TO ww_runtime;
-- The erase trigger records a suppression if an imported row is removed.
GRANT INSERT ON legacy_suppressions TO ww_runtime;
