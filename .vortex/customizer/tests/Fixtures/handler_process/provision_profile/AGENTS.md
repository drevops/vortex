@@ -30,7 +30,6 @@
 ahoy login  # Get admin login URL
 
 # Build & Database
-./vendor/bin/vortex pull db    # Pull the database
 ahoy fresh                     # Start from scratch and provision the site
 ./vendor/bin/vortex provision  # Load the database and apply the code
 ./vendor/bin/vortex export db  # Export the current local database
