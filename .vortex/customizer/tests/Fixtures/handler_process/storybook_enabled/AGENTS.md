@@ -51,6 +51,11 @@
 ahoy lint     # Check code style
 ahoy lint-fix # Auto-fix code style
 
+# Storybook
+ahoy run-storybook               # Develop components: live Storybook that regenerates stories as they change
+ahoy compile-storybook           # Rebuild the component library served at /storybook
+ahoy generate-storybook-stories  # Generate stories only ("--watch" to keep regenerating)
+
 # PHPUnit testing
 ahoy test            # Run PHPUnit tests
 ahoy test-unit       # Run PHPUnit Unit tests
