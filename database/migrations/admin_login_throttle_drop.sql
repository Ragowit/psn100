-- Drops the table that the admin login counted wrong passwords in. They are counted in ip_rate_limit now.
-- Run it after uploading the code that no longer uses the table. That code works before and after this script.
DROP TABLE `admin_login_throttle`;
