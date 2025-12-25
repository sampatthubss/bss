# charity

Developing an Admin Dashboard for a Charity Organzation
Using XAMPP now. Earlier using Laragon.

Mr. Ramesh B.E / Mr. Ramesh Mayya / Mr. Chandrashekar / Mr. Rajaram / Mr. Guruprasad / Mr. Prahalad Patil / Mr. Raju (or Mr. Babu),

A. Year wise report of donations made by individual donors. They enter the Name or Pan or Aadhar Number of Phone and if there are more matching the search criteria, we display in a popup (like we do for Locate existing donors in Add Donation page) and when they choose the donor, we need to provide a year wise report of donations made by the donor in PDF or XLSX format and the total amount column displayed evey year. This can be a separate section in the Donations Report.

B. They choose a period - Last 5 Years, last 4 Years, Last 3 Years, Last 2 Years, Last 1 Year, Last 6 Months, Last 3 Months & Last One month or a custom Start and End date) and for the period chosen, they want the list of donrs who have not donated during this time.

2. Edit and Delete Donor and/or Donation can only be provided to Super Admin (Users at the Org level who has access to all branches). We need to create a super admin who belongs to the organization and by default has access to all Donors/Donations of all branches under the organization. So when they add a donation (by any user who has access to add a donation, we should automatically lock that field so that it can never be deleted by anyone other than the Super Admin.

3. Receipt - They want the option of printing two copies by default - One to the donor and the other to the office. The office copy should have Office Copy printed at the top of the page.

4. In the List of Donations we display in the Dashboard page, they do not want the option Edit and Delete corresponding to each donor. They want this in the Donations Report page (~ List of Donations page) and in the List of Donors page).

5. They want to ask for Aadhar Number in Add/Edit Donation page and should be treated simialr to how we are treating the Pan number (encrypted and masked if displayed anywhere else than the receipts).

6. In Add Donation page, we need to add a different payment mode - Kind. When they choose "Kind", the amount should be defaulted to 0 and we need to enable a few more fields to store what is the donor giving as Kind (examples of donations being of "Kind" - Rice (N Kgs), Sugar, Grocery Items, Bed, etc.).

7. In Add Donation field, we should provide an option to capture why the donation is being given. For example, some donors give donation on someone's birthday or wedding anniversary or death anniversary or birth of a child, etc.

8. When they add a donation, they want to know the details of how a thank you acknowledgement message can be sent by whatsApp and/or mail. Is it free or should we pay any service/license cost?

9. They want to know if all events between the login and logout should be captured in a log.

php -r 'echo base64_encode(random_bytes(32)) . PHP_EOL;'

DELETE FROM `charity_db`.`donations` WHERE 1;
DELETE FROM `charity_db`.`donors` WHERE 1;

ALTER TABLE donations AUTO_INCREMENT = 1;
ALTER TABLE donors AUTO_INCREMENT = 1;

SELECT * FROM donations WHERE donation_id > 2581 ORDER BY receipt_date DESC;
SELECT * FROM donors;
SELECT SUM(donation_amount) FROM donations WHERE donation_id > 2581;
