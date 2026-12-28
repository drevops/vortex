@@ -22,3 +22,32 @@
 | `npm run watch`     | Watch for changes and rebuild automatically    |
 | `npm run lint`      | Check code style (JS and SCSS)                 |
 | `npm run lint-fix`  | Fix code style issues automatically            |
+
+## Storybook
+
+| Command                   | Description                             |
+|---------------------------|-----------------------------------------|
+| `npm run storybook`       | Start the Storybook development server  |
+| `npm run storybook-build` | Build the static Storybook application  |
+
+In the project, `ahoy run-storybook` and `ahoy compile-storybook` run these
+scripts inside the CLI container, with the dependencies installed for it.
+
+To run Storybook on the host instead, reinstall the dependencies for the
+host, keep the stories regenerating in the container, and set
+`STORYBOOK_SERVER_URL` to the site URL shown by `ahoy info`:
+
+```bash
+rm -rf node_modules && npm ci
+ahoy generate-storybook-stories --watch # In a second terminal.
+STORYBOOK_SERVER_URL=http://<site-url> npm run storybook
+```
+
+Before you use the `ahoy` front-end commands again, run
+`ahoy install-frontend` to reinstall the dependencies for the container.
+
+You write stories in Twig as `<component>.stories.twig`.
+`drush storybook:generate-all-stories --omit-server-url` compiles them into
+`<component>.stories.json`. Without `--omit-server-url`, each compiled story
+carries the Drush site URL, which overrides the render endpoint that
+`.storybook/preview.js` resolves.
