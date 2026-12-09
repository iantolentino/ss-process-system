# LOCAL ONLY: writes realistic demo files (PDF / Word / Excel) for the 33 demo document versions.
# Output: database/demo_files/out/<version id>.<ext> + manifest.json. apply_demo_files.php then points a demo database at them.
# Usage: python database/demo_files/make_demo_files.py
# Fictional content for the demo only: cleared with the demo data after testing (deliverables/pps-test/pps_clear_demo_data.sql).
import json, os
from reportlab import rl_config
rl_config.useA85 = 0   # plain Flate streams: the site's PDF text reader (backend/services/doctext.php) can read them for search
from reportlab.lib.pagesizes import A4
from reportlab.lib import colors
from reportlab.lib.units import mm
from reportlab.lib.styles import ParagraphStyle
from reportlab.platypus import BaseDocTemplate, Frame, PageTemplate, Paragraph, Spacer, Table, TableStyle, KeepTogether
import docx
from docx.shared import Pt, Cm, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
import xlsxwriter

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, 'out')
LOGO = os.path.join(HERE, '..', '..', 'frontend', 'assets', 'logo.png')
BLUE = colors.HexColor('#094BC1'); INK = colors.HexColor('#37352F'); MUTED = colors.HexColor('#787774'); LINE = colors.HexColor('#DCDCD8'); SOFT = colors.HexColor('#F3F5F9')
COMPANY = 'Strata Staff'

# ---------- content ----------
# Each entry: version id -> dict. Sections are (heading, [paragraphs or bullet lists]); a list item starting with '- ' is a bullet.
EFF1, EFF2 = '12 November 2026', '21 November 2026'

def policy(no, dept, version, eff, review, prepared, purpose, scope, rules, resp, related, history, defs=None):
    s = [('Purpose', [purpose]), ('Scope', [scope])]
    if defs: s.append(('Definitions', defs))
    s += [('Policy', rules), ('Responsibilities', resp), ('Related documents', related)]
    return dict(kind='pdf', no=no, dept=dept, version=version, eff=eff, review=review, prepared=prepared, sections=s, history=history)

H = lambda *rows: list(rows)   # revision history rows: (version, date, change)

DOCS = {
 1: dict(title='Annual Leave Policy', **policy('SS-HR-POL-001', 'HR - People & Culture', '1.0', EFF1, '12 November 2027', 'Grace Tan',
    'To set out how annual leave is earned, requested and approved, so that everyone gets their rest and teams stay covered.',
    'All regular and probationary employees of Strata Staff, in the office, hybrid or remote.',
    ['- Regular employees earn 15 days of paid annual leave per calendar year, credited at 1.25 days per month of service.',
     '- Probationary employees earn leave from their first day but may use it only after 3 months of service.',
     '- Request leave at least 10 working days ahead using the Leave Request Form. Emergency leave may be filed within 2 working days after returning.',
     '- Your manager approves or declines within 3 working days. Leave is confirmed only when approved in writing.',
     '- Up to 5 unused days carry over to the next year and must be used by 31 March; the rest is forfeited unless HR approves otherwise.',
     '- Unused leave is not converted to cash, except on separation as required by law.'],
    ['- Employee: plan leave early and hand over work before leaving.', '- Manager: approve fairly, keep the team covered and record the decision.', '- HR: keep leave balances and answer questions about entitlements.'],
    ['- Leave Request Form (SS-HR-FRM-001)', '- Holiday Schedule 2027 (memo)', '- Code of Conduct (SS-HR-POL-002)'],
    H(('1.0', EFF1, 'First issue')))),
 3: dict(title='Code of Conduct', **policy('SS-HR-POL-002', 'HR - People & Culture', '1.0', EFF1, '19 March 2027', 'Carla Mendoza',
    'To describe the behaviour we expect from everyone at Strata Staff, towards each other, our clients and the public.',
    'All employees, trainees and contractors while working, on company premises, at client sites and online when representing the company.',
    ['- Treat colleagues and clients with respect. Harassment, bullying and discrimination of any kind are not tolerated.',
     '- Avoid conflicts of interest. Tell your manager about any outside work, gift or relationship that could affect your decisions.',
     '- Gifts from clients or suppliers above PHP 2,000 in value must be declared to HR.',
     '- Keep company and client information confidential, during and after your employment.',
     '- Use company time, equipment and money only for work.',
     '- Report concerns to your manager, HR or the confidential email ethics@stratastaff.example. Reports made in good faith are protected.'],
    ['- Every employee: read, confirm and follow this code.', '- Managers: lead by example and act on reports.', '- HR: investigate reports fairly and keep records.'],
    ['- Information Security Policy (SS-IT-POL-001)', '- Data Privacy Policy (SS-LG-POL-001)', '- Acceptable Use of Company Equipment (SS-IT-POL-002)'],
    H(('1.0', EFF1, 'First issue')))),
 4: dict(title='Remote Work Policy', **policy('SS-HR-POL-003', 'HR - People & Culture', '2.1', EFF1, '31 May 2027', 'Carla Mendoza',
    'To make sure people who work fully remotely stay safe, reachable and productive.',
    'Employees approved by HR and their client account to work fully from home. Hybrid arrangements follow the Hybrid Work Arrangement Policy.',
    ['- Core hours are 09:00 to 15:00 Manila time; be reachable on chat and phone during core hours.',
     '- Work only from the address registered with HR. Tell HR before working from another place for more than 2 days.',
     '- Your workspace must pass the HWA Home Space Checklist before remote work starts, and again every 12 months.',
     '- Use the company VPN for every work system. Do not let family members use company equipment.',
     '- Attend on-site days requested by your manager with at least 2 working days of notice.',
     '- Internet and electricity allowance: PHP 1,500 per month, paid with payroll.'],
    ['- Employee: keep the workspace, connection and equipment ready for work.', '- Manager: agree goals and check in at least weekly.', '- IT: support remote equipment and access.'],
    ['- Hybrid Work Arrangement Policy (SS-HR-POL-004)', '- HWA Home Space Checklist (SS-IT-FRM-002)', '- Information Security Policy (SS-IT-POL-001)'],
    H(('1.0', '15 March 2025', 'First issue'), ('2.0', '1 February 2026', 'Core hours and allowance added'), ('2.1', EFF1, 'Clarified the registered work address rule')))),
 8: dict(title='Information Security Policy', **policy('SS-IT-POL-001', 'Information Technology', '1.0', EFF2, '19 April 2027', 'Patrick Lim',
    'To protect company and client information from loss, theft and misuse.',
    'Everyone who uses Strata Staff systems, devices or information, including contractors.',
    ['- Use a password of at least 8 characters that you do not use anywhere else.',
     '- Lock your screen (Windows + L) whenever you leave your desk.',
     '- Report a lost laptop or phone, or a suspicious email, to IT within 1 hour.',
     '- Do not store client files on personal devices or personal cloud accounts.',
     '- Install software only through IT.'],
    ['- Every user: follow these rules and report incidents quickly.', '- IT: manage accounts, devices and security updates.', '- Managers: remove access when someone leaves the team.'],
    ['- Acceptable Use of Company Equipment (SS-IT-POL-002)', '- Data Privacy Policy (SS-LG-POL-001)', '- IT Helpdesk Guide (SS-IT-MAN-001)'],
    H(('1.0', EFF2, 'First issue')))),
 9: dict(title='Information Security Policy', **policy('SS-IT-POL-001', 'Information Technology', '2.0', EFF2, '19 April 2027', 'Patrick Lim',
    'To protect company and client information from loss, theft and misuse.',
    'Everyone who uses Strata Staff systems, devices or information, including contractors.',
    ['- Use a strong password of at least 12 characters that you do not use anywhere else; a passphrase of 4 words is easy to remember.',
     '- Turn on multi-factor authentication (MFA) for email, VPN and every client system that supports it.',
     '- Change your password at once if you think someone else knows it.',
     '- Lock your screen (Windows + L) whenever you leave your desk.',
     '- Report a lost laptop or phone, or a suspicious email, to IT within 1 hour.',
     '- Do not store client files on personal devices or personal cloud accounts.',
     '- Install software only through IT.'],
    ['- Every user: follow these rules and report incidents quickly.', '- IT: manage accounts, MFA, devices and security updates.', '- Managers: remove access when someone leaves the team.'],
    ['- Acceptable Use of Company Equipment (SS-IT-POL-002)', '- Data Privacy Policy (SS-LG-POL-001)', '- IT Helpdesk Guide (SS-IT-MAN-001)'],
    H(('1.0', EFF2, 'First issue'), ('2.0', EFF2, 'Added MFA and password rules')))),
 10: dict(title='Data Privacy Policy', **policy('SS-LG-POL-001', 'Legal & Business Compliance', '1.0', EFF2, '16 December 2026', 'Patrick Lim',
    'To explain how Strata Staff collects, uses and protects personal data, in line with the Data Privacy Act of 2012.',
    'All personal data of employees, applicants, clients and their customers handled by Strata Staff, on paper or in any system.',
    ['- We collect only the personal data we need for a clear work purpose, and keep it only as long as needed.',
     '- Personal data is shared only with people who need it for their work, and with clients only under a signed agreement.',
     '- Report a possible data breach to the Data Protection Officer immediately, and no later than 24 hours after you notice it.',
     '- Requests from staff or clients to see, correct or delete their data go to Legal, who answer within 15 working days.',
     '- Paper records with personal data are kept locked and shredded when no longer needed.'],
    ['- Every employee: handle personal data carefully and report breaches.', '- Data Protection Officer: advise, handle breaches and keep the privacy register.', '- Legal: answer data requests and review client agreements.'],
    ['- Information Security Policy (SS-IT-POL-001)', '- Code of Conduct (SS-HR-POL-002)'],
    H(('1.0', EFF2, 'First issue')),
    defs=['- Personal data: any information that identifies a person, such as a name, address, ID number or photo.', '- Data breach: personal data lost, stolen, or seen by someone who should not see it.'])),
 11: dict(title='Hybrid Work Arrangement Policy', **policy('SS-HR-POL-004', 'HR - People & Culture', '1.0', EFF2, '16 September 2027', 'Patrick Lim',
    'To set the rules for working partly from home and partly from the office (HWA).',
    'Regular employees approved for HWA by HR and their client account.',
    ['- Who can apply: regular employees with at least 6 months of service, approved by HR and the client.',
     '- The home setup must pass the IT Home Space Assessment (HWA Home Space Checklist) before HWA starts.',
     '- Office days are agreed with your manager; the default is 3 office days per week.',
     '- Attendance and productivity are monitored the same way as in the office.',
     '- HWA can be paused by the company with 5 working days of notice.'],
    ['- Employee: keep the home setup ready and follow the agreed schedule.', '- Manager: agree office days and review the arrangement every quarter.', '- IT: run the home space assessment.'],
    ['- Remote Work Policy (SS-HR-POL-003)', '- HWA Home Space Checklist (SS-IT-FRM-002)'],
    H(('1.0', EFF2, 'First issue')))),
 12: dict(title='Hybrid Work Arrangement Policy', **policy('SS-HR-POL-004', 'HR - People & Culture', '1.1', EFF2, '16 September 2027', 'Patrick Lim',
    'To set the rules for working partly from home and partly from the office (HWA).',
    'Regular employees approved for HWA by HR and their client account.',
    ['- Who can apply: regular employees with at least 6 months of service, approved by HR and the client.',
     '- The home setup must pass the IT Home Space Assessment (HWA Home Space Checklist) before HWA starts.',
     '- Office days are agreed with your manager; the default is 3 office days per week.',
     '- Laptops for HWA, through FAD (Finance and Admin Department), in one of three ways: paid by the client; staggered payment by the employee over 12 months through payroll; or a monthly rental of PHP 1,200.',
     '- Attendance and productivity are monitored the same way as in the office.',
     '- HWA can be paused by the company with 5 working days of notice.'],
    ['- Employee: keep the home setup ready and follow the agreed schedule.', '- Manager: agree office days and review the arrangement every quarter.', '- IT: run the home space assessment.', '- FAD: arrange the laptop option and the payroll deduction.'],
    ['- Remote Work Policy (SS-HR-POL-003)', '- HWA Home Space Checklist (SS-IT-FRM-002)'],
    H(('1.0', EFF2, 'First issue'), ('1.1', EFF2, 'Added FAD laptop payment options')))),
 13: dict(title='Overtime and Holiday Pay Policy', **policy('SS-FN-POL-001', 'Accounting and Finance', '1.0', EFF2, '28 April 2027', 'Patrick Lim',
    'To make overtime and holiday work fair, approved in advance and paid correctly.',
    'All non-managerial employees.',
    ['- Overtime must be approved by your manager before it is worked. Unapproved overtime is not paid.',
     '- File the Overtime Request Form within 3 working days after the overtime.',
     '- Overtime is paid at 125% of the hourly rate on regular days and 130% on rest days.',
     '- Work on a regular holiday is paid at 200% for the first 8 hours; special non-working days at 130%.',
     '- Holiday pay follows the national holiday calendar announced in the yearly Holiday Schedule memo.'],
    ['- Employee: get approval first and file on time.', '- Manager: approve only needed overtime.', '- Finance: compute and pay with the next payroll.'],
    ['- Overtime Request Form (SS-HR-FRM-002)', '- Holiday Schedule 2027 (memo)'],
    H(('1.0', EFF2, 'First issue')))),
 14: dict(title='Acceptable Use of Company Equipment', **policy('SS-IT-POL-002', 'Information Technology', '1.0', EFF2, '8 June 2027', 'Patrick Lim',
    'To keep company laptops, phones and accessories safe and used for work.',
    'All company-owned equipment, wherever it is used.',
    ['- Company laptops are for work. Light personal use (reading the news on a break) is fine; streaming, gaming and personal business are not.',
     '- Do not install software without IT approval.',
     '- Keep equipment with you or locked away; never leave a laptop in a car.',
     '- Damage or loss through carelessness may be charged to the employee.',
     '- Return all equipment, chargers and ID cards on your last day; IT signs the return slip.'],
    ['- Employee: take care of the equipment given to you.', '- IT: issue, track and recover equipment.'],
    ['- Information Security Policy (SS-IT-POL-001)'],
    H(('1.0', EFF2, 'First issue')))),
 15: dict(title='Expense Reimbursement Policy', **policy('SS-FN-POL-002', 'Accounting and Finance', '1.0', EFF2, '18 July 2027', 'Patrick Lim',
    'To pay back work expenses quickly and fairly, with proper records.',
    'Expenses paid personally by employees for approved company work.',
    ['- Submit the Expense Claim Form with original paper receipts within 30 days of the expense.',
     '- Your manager approves, then Finance pays on the next payroll.',
     '- Meals during client visits: up to PHP 500 per person per day.',
     '- Transport: actual fare, or PHP 15 per km for your own car.',
     '- Alcohol, fines and personal items are not reimbursed.'],
    ['- Employee: keep receipts and claim on time.', '- Manager: check the claim is for work.', '- Finance: check receipts and pay.'],
    ['- Expense Claim Form (SS-FN-FRM-001)'],
    H(('1.0', EFF2, 'First issue')))),
 16: dict(title='Expense Reimbursement Policy', **policy('SS-FN-POL-002', 'Accounting and Finance', '1.2', EFF2, '18 July 2027', 'Patrick Lim',
    'To pay back work expenses quickly and fairly, with proper records.',
    'Expenses paid personally by employees for approved company work.',
    ['- Submit the Expense Claim Form with receipts within 30 days of the expense. A clear photo or scan of the receipt is accepted.',
     '- Your manager approves, then Finance pays on the next payroll.',
     '- Meals during client visits: up to PHP 750 per person per day.',
     '- Transport: actual fare, or PHP 15 per km for your own car.',
     '- Alcohol, fines and personal items are not reimbursed.'],
    ['- Employee: keep receipts (or photos of them) and claim on time.', '- Manager: check the claim is for work.', '- Finance: check receipts and pay.'],
    ['- Expense Claim Form (SS-FN-FRM-001)'],
    H(('1.0', EFF2, 'First issue'), ('1.1', EFF2, 'Transport rate per km added'), ('1.2', EFF2, 'Raised the meal limit; receipts can be photos')))),
 27: dict(title='Office Safety and Visitor Policy', **policy('SS-BF-POL-001', 'Building and Facilities', '1.0', EFF2, '9 June 2027', 'Patrick Lim',
    'To keep everyone in the office safe and to know who is in the building at all times.',
    'All employees, visitors, contractors and delivery staff at Strata Staff offices.',
    ['- All visitors sign in at reception, wear a visitor badge and are escorted by their host.',
     '- Visitors may not enter the production floor without a signed confidentiality form.',
     '- Know your nearest fire exit and assembly point; fire drills are held twice a year.',
     '- Report spills, broken furniture or other hazards to Facilities right away.',
     '- In an emergency call building security on local 100, then follow the floor marshals.'],
    ['- Host: sign in and escort visitors.', '- Facilities: keep exits clear and run drills.', '- Floor marshals: lead evacuation and do the headcount.'],
    ['- Code of Conduct (SS-HR-POL-002)'],
    H(('1.0', EFF2, 'First issue')))),
 28: dict(title='Brand and Website Policy', **policy('SS-MW-POL-001', 'Marketing and WebDev', '1.0', EFF2, '9 June 2027', 'Patrick Lim',
    'To keep the Strata Staff name, logo and website consistent and correct.',
    'Everyone who makes material that carries the company name: slides, emails, social media, proposals and web pages.',
    ['- Use only the approved logo files from the Marketing shared drive; do not stretch, recolour or redraw the logo.',
     '- Brand colours: Strata blue #094BC1 and Strata green #00544E on white.',
     '- Website changes are requested from Marketing and WebDev with at least 5 working days of notice.',
     '- Only Marketing posts on the company social media accounts.',
     '- Client logos are used only with the client\'s written permission.'],
    ['- Everyone: use the approved templates.', '- Marketing and WebDev: keep templates up to date and approve public material.'],
    ['- Code of Conduct (SS-HR-POL-002)'],
    H(('1.0', EFF2, 'First issue')))),
 29: dict(title='Discount Approval Policy', **policy('SS-SD-POL-001', 'Sales and Development', '1.0', EFF2, '9 June 2027', 'Patrick Lim',
    'To make sure discounts are given for a good reason and approved at the right level.',
    'All price discounts, free trial periods and special terms offered to clients or prospects.',
    ['- Up to 5% off the list price: the Sales Account Manager may approve.',
     '- Over 5% and up to 15%: the Head of Sales approves.',
     '- Over 15%, or free periods longer than 1 month: Executive Services approves.',
     '- Every discount is recorded in the CRM with the reason and the approver.',
     '- Discounts are not promised to a client before approval.'],
    ['- Account Manager: request and record discounts.', '- Head of Sales: approve within 2 working days.', '- Finance: check invoices against approved discounts.'],
    ['- Delegation of Authority Policy (SS-ES-POL-001)'],
    H(('1.0', EFF2, 'First issue')))),
 30: dict(title='Training Attendance Policy', **policy('SS-TD-POL-001', 'Training and Development', '1.0', EFF2, '9 June 2027', 'Patrick Lim',
    'To make sure required training is attended and recorded.',
    'All employees enrolled in required or approved training, in person or online.',
    ['- Required training (onboarding, security, privacy) must be completed within the given deadline.',
     '- Be on time; arriving more than 15 minutes late counts as absent for in-person sessions.',
     '- If you cannot attend, tell Training and your manager at least 1 working day ahead and book the next session.',
     '- Attendance and test results are recorded in your training file.',
     '- Paid external courses over PHP 20,000 may need a training agreement.'],
    ['- Employee: attend and complete on time.', '- Manager: release staff for training.', '- Training and Development: schedule, record and report.'],
    ['- New Hire Orientation Manual (SS-HR-MAN-001)'],
    H(('1.0', EFF2, 'First issue')))),
 31: dict(title='Process Change Policy', **policy('SS-PO-POL-001', 'Process and Operations', '1.0', EFF2, '9 June 2027', 'Patrick Lim',
    'To make sure changes to how we work are agreed, written down and shared before they start.',
    'Every documented process in the Process & Policy Library System (PPS).',
    ['- Anyone may suggest a change with "Suggest a change" on the process page.',
     '- The process owner reviews suggestions within 5 working days.',
     '- Changes are saved as a new version in PPS; staff see a change only after an admin approves it.',
     '- Big changes (new steps, new roles, new tools) are announced to the team before they start.',
     '- Each process is checked at least once every 6 months and marked "confirmed still correct".'],
    ['- Process owner: keep the process current.', '- Admin: approve versions.', '- Process and Operations: run the 6-month check-up.'],
    ['- Delegation of Authority Policy (SS-ES-POL-001)'],
    H(('1.0', EFF2, 'First issue')))),
 32: dict(title='Delegation of Authority Policy', **policy('SS-ES-POL-001', 'Executive Services', '1.0', EFF2, '9 June 2027', 'Patrick Lim',
    'To say who may approve what, so decisions are fast and controlled.',
    'Spending, hiring, contracts and discounts across the company.',
    ['- Purchases up to PHP 50,000: department head. Up to PHP 250,000: Finance head. Above: Executive Services.',
     '- New hires within the approved headcount: department head and HR. Above headcount: Executive Services.',
     '- Client contracts and changes to them: Executive Services, after Legal review.',
     '- Discounts follow the Discount Approval Policy.',
     '- An approver may not approve their own request or expense.'],
    ['- Approvers: approve within their limit and keep records.', '- Finance: refuse payments without the right approval.'],
    ['- Discount Approval Policy (SS-SD-POL-001)', '- Expense Reimbursement Policy (SS-FN-POL-002)'],
    H(('1.0', EFF2, 'First issue')))),
}

def manual(no, dept, version, eff, prepared, sections, history, table=None):
    return dict(kind='pdf', no=no, dept=dept, version=version, eff=eff, review='', prepared=prepared, sections=sections, history=history, table=table)

DOCS.update({
 5: dict(title='Support Handbook', **manual('SS-CS-MAN-001', 'Client Success', '1.0', EFF1, 'Carla Mendoza', [
    ('Who we are', ['The Support team answers client questions by chat, email and phone, and makes sure every ticket ends with a happy client.']),
    ('Working hours', ['- Day shift 06:00-15:00 and mid shift 13:00-22:00 Manila time.', '- Breaks are scheduled in the team calendar; tell your Team Lead before changing one.']),
    ('Handling a ticket', ['- Answer new chats within 60 seconds and emails within 4 hours.', '- Greet the client by name, confirm the problem, and say what happens next.', '- Log every contact in the ticket, even a short call.', '- Close the ticket only when the client confirms the issue is solved.']),
    ('When to escalate', ['Use the Client Escalation Guide: a service outage, a complaint about a person, or a refund request over PHP 10,000 goes to the Team Lead at once.']),
    ('Quality', ['Team Leads review 5 tickets per agent each week and share feedback in the weekly one-to-one.'])],
    H(('1.0', EFF1, 'First issue')))),
 17: dict(title='New Hire Orientation Manual', **manual('SS-HR-MAN-001', 'HR - People & Culture', '3.0', EFF2, 'Patrick Lim', [
    ('Welcome to Strata!', ['We are glad you are here. This manual tells you what happens in your first weeks and where to find help.']),
    ('Day 1', ['- Report to reception at 08:30 with a valid ID.', '- IT gives you your laptop, email and system accounts.', '- HR walks you through the Code of Conduct and your contract.']),
    ('Week 1', ['- Meet your team and your Team Lead.', '- Read your department handbook in PPS (My department).', '- Complete the security and privacy e-learning.']),
    ('Week 2', ['- Work through your onboarding checklist in PPS (My checklist).', '- Shadow a teammate on live work.']),
    ('Working hybrid', ['After 6 months you may apply for a hybrid arrangement; see the Hybrid Work Arrangement Policy.']),
    ('Who to ask', ['- Your Team Lead: daily work.', '- HR: pay, leave and benefits.', '- IT Helpdesk: accounts and equipment (local 200).'])],
    H(('1.0', '10 January 2024', 'First issue'), ('2.0', '5 May 2025', 'Added the PPS onboarding checklist'), ('3.0', EFF2, 'Updated for hybrid work')))),
 18: dict(title='IT Helpdesk Guide', **manual('SS-IT-MAN-001', 'Information Technology', '1.0', EFF2, 'Patrick Lim', [
    ('How to ask IT for help', ['- Email helpdesk@stratastaff.example or call local 200.', '- Say what you were doing, what you saw (a screenshot helps) and how urgent it is.']),
    ('How fast we answer', ['- Urgent, you cannot work: call; we respond within 30 minutes.', '- Not urgent: email; we respond within 1 working day.']),
    ('Common fixes', ['- Forgot your password: use "Forgot password" on the sign-in page.', '- VPN will not connect: restart the laptop, then try again before calling.', '- Printer jam: see the guide on the printer, or call Facilities.']),
    ('Before you call', ['Have your laptop asset tag ready (sticker under the laptop).'])],
    H(('1.0', EFF2, 'First issue')))),
 26: dict(title='IT Helpdesk Guide', **manual('SS-IT-MAN-001', 'Information Technology', '1.1', EFF2, 'Jon Reyes', [
    ('How to ask IT for help', ['- Fastest: the helpdesk chat at chat.stratastaff.example/helpdesk (07:00-22:00).', '- Or email helpdesk@stratastaff.example, or call local 200.', '- Say what you were doing, what you saw (a screenshot helps) and how urgent it is.']),
    ('How fast we answer', ['- Urgent, you cannot work: call; we respond within 30 minutes.', '- Chat: within 10 minutes during chat hours.', '- Not urgent: email; we respond within 1 working day.']),
    ('Common fixes', ['- Forgot your password: use "Forgot password" on the sign-in page.', '- VPN will not connect: restart the laptop, then try again before calling.', '- Printer jam: see the guide on the printer, or call Facilities.']),
    ('Before you call', ['Have your laptop asset tag ready (sticker under the laptop).'])],
    H(('1.0', EFF2, 'First issue'), ('1.1', EFF2, 'Added the helpdesk chat link')))),
 25: dict(title='Client Escalation Guide', **manual('SS-CS-MAN-002', 'Client Success', '1.0', EFF2, 'Maria Santos', [
    ('Why escalate', ['Some problems need a senior person quickly. Escalating early protects the client and the account.']),
    ('Escalation levels', ['TABLE']),
    ('How to escalate', ['- Message the person in the team chat and call if there is no answer in 10 minutes.', '- Write: client, ticket number, what happened, what the client wants, what you tried.', '- Tell the client who now owns the issue and when they will hear back.']),
    ('After it is solved', ['Add a short note to the ticket on what caused it, so the team can learn from it.'])],
    H(('1.0', EFF2, 'First issue')), table=[['Level', 'When', 'Who', 'Respond within'],
        ['1', 'Client unhappy with an answer', 'Team Lead', '1 hour'],
        ['2', 'Service down for one client, or a complaint about a person', 'Client Success Manager', '30 minutes'],
        ['3', 'Service down for many clients, legal threat, or data breach', 'Head of Client Success + IT + Legal', '15 minutes']])),
})

def memo(frm, to, date, subject, body, ref):
    return dict(kind='memo', frm=frm, to=to, date=date, subject=subject, body=body, ref=ref)

DOCS.update({
 7: dict(title='Office Hours Update', version='1.0', **memo('HR - People & Culture', 'All staff', '12 November 2026', 'New office hours from 1 December 2026', [
    'Starting Monday, 1 December 2026, the office opens at 07:00 and closes at 21:00, Monday to Friday. Saturday hours stay 08:00 to 12:00.',
    'Reception, the pantry and IT walk-in support follow the new hours. After 21:00, use the side entrance with your ID card.',
    'Shift schedules are not affected; your Team Lead will confirm if your team changes anything.',
    'Thank you.'], 'MEMO-HR-2026-041')),
 23: dict(title='Holiday Schedule 2027', version='1.0', **memo('HR - People & Culture', 'All staff', '21 November 2026', 'Holiday schedule for 2027', [
    'Please see below the regular holidays and special non-working days for 2027. The office is closed on these days unless your client account requires coverage.',
    'TABLE',
    'Eid\'l Fitr and Eid\'l Adha are set by proclamation; we will confirm the dates once announced. Work on a holiday is paid under the Overtime and Holiday Pay Policy.',
    'Please plan your leave early, especially around Holy Week and December.'], 'MEMO-HR-2026-044'),
    table=[['Date', 'Day', 'Holiday', 'Type'],
        ['1 January', 'Friday', "New Year's Day", 'Regular'], ['25 March', 'Thursday', 'Maundy Thursday', 'Regular'], ['26 March', 'Friday', 'Good Friday', 'Regular'],
        ['9 April', 'Friday', 'Araw ng Kagitingan', 'Regular'], ['1 May', 'Saturday', 'Labor Day', 'Regular'], ['12 June', 'Saturday', 'Independence Day', 'Regular'],
        ['30 August', 'Monday', 'National Heroes Day', 'Regular'], ['1 November', 'Monday', "All Saints' Day", 'Special'], ['30 November', 'Tuesday', 'Bonifacio Day', 'Regular'],
        ['8 December', 'Wednesday', 'Feast of the Immaculate Conception', 'Special'], ['24 December', 'Friday', 'Christmas Eve', 'Special'], ['25 December', 'Saturday', 'Christmas Day', 'Regular'],
        ['30 December', 'Thursday', 'Rizal Day', 'Regular'], ['31 December', 'Friday', 'Last day of the year', 'Special']]),
 24: dict(title='System Maintenance Notice', version='1.0', **memo('IT Department', 'All staff', '21 November 2026', 'Email and VPN maintenance on Saturday, 5 December', [
    'Email and VPN will be unavailable on Saturday, 5 December 2026, from 10:00 to 14:00 Manila time while we upgrade the mail server and VPN gateway.',
    'What to do: save your work and sign out of the VPN before 10:00. Teams working that Saturday will receive phone numbers to reach their clients.',
    'Client systems that you open in your browser without the VPN are not affected.',
    'If anything still does not work after 14:00, contact the IT Helpdesk on local 200.'], 'MEMO-IT-2026-017')),
})

# Forms
DOCS.update({
 2: dict(title='Leave Request Form (old)', kind='docx_leave', version='1.0', no='SS-HR-FRM-001 (superseded)', old=True),
 6: dict(title='Leave Request Form', kind='docx_leave', version='1.0', no='SS-HR-FRM-001'),
 19: dict(title='Overtime Request Form', kind='docx_ot', version='1.0', no='SS-HR-FRM-002'),
 22: dict(title='HWA Home Space Checklist', kind='docx_hwa', version='1.0', no='SS-IT-FRM-002'),
 20: dict(title='Expense Claim Form', kind='xlsx_expense', version='1.0', no='SS-FN-FRM-001'),
 33: dict(title='Client Go-Live Checklist', kind='xlsx_golive', version='1.0', no='SS-OI-FRM-001'),
 21: dict(title='IT Access Request Form', kind='pdf_access', version='1.0', no='SS-IT-FRM-001'),
})

# ---------- PDF ----------
ST = dict(
    body=ParagraphStyle('body', fontName='Helvetica', fontSize=10, leading=14.5, textColor=INK, spaceAfter=6),
    bullet=ParagraphStyle('bullet', fontName='Helvetica', fontSize=10, leading=14.5, textColor=INK, leftIndent=14, bulletIndent=2, spaceAfter=3),
    h1=ParagraphStyle('h1', fontName='Helvetica-Bold', fontSize=19, leading=23, textColor=INK, spaceAfter=4),
    kicker=ParagraphStyle('kicker', fontName='Helvetica-Bold', fontSize=8.5, leading=11, textColor=BLUE, spaceAfter=2),
    h2=ParagraphStyle('h2', fontName='Helvetica-Bold', fontSize=12, leading=16, textColor=BLUE, spaceBefore=10, spaceAfter=5),
    cell=ParagraphStyle('cell', fontName='Helvetica', fontSize=9, leading=12, textColor=INK),
    cellb=ParagraphStyle('cellb', fontName='Helvetica-Bold', fontSize=9, leading=12, textColor=INK),
    small=ParagraphStyle('small', fontName='Helvetica', fontSize=8.5, leading=11, textColor=MUTED),
)

def page_deco(label):
    def draw(c, d):
        w, h = A4
        c.saveState()
        c.drawImage(LOGO, 18 * mm, h - 22 * mm, width=38 * mm, height=38 * mm * 221 / 963, mask='auto')
        c.setFont('Helvetica', 8.5); c.setFillColor(MUTED)
        c.drawRightString(w - 18 * mm, h - 15 * mm, label)
        c.setStrokeColor(BLUE); c.setLineWidth(1.2); c.line(18 * mm, h - 25 * mm, w - 18 * mm, h - 25 * mm)
        c.setStrokeColor(LINE); c.setLineWidth(.5); c.line(18 * mm, 17 * mm, w - 18 * mm, 17 * mm)
        c.drawString(18 * mm, 12 * mm, f'{COMPANY} - Internal use only. Printed copies are uncontrolled; check PPS for the current version.')
        c.drawRightString(w - 18 * mm, 12 * mm, f'Page {d.page}')
        c.restoreState()
    return draw

def build_pdf(path, label, story):
    d = BaseDocTemplate(path, pagesize=A4, leftMargin=18 * mm, rightMargin=18 * mm, topMargin=32 * mm, bottomMargin=24 * mm,
                        title=label, author=COMPANY, subject=label, creator='PPS demo data')
    d.addPageTemplates([PageTemplate(frames=[Frame(d.leftMargin, d.bottomMargin, d.width, d.height, id='f')], onPage=page_deco(label))])
    d.build(story)

def grid(rows, widths, head=True, pad=4):   # pad: bigger for blank form fields people write in
    data = [[Paragraph(str(c), ST['cellb'] if head and i == 0 else ST['cell']) for c in r] for i, r in enumerate(rows)]
    t = Table(data, colWidths=widths, repeatRows=1 if head else 0)
    style = [('GRID', (0, 0), (-1, -1), .5, LINE), ('VALIGN', (0, 0), (-1, -1), 'TOP'), ('TOPPADDING', (0, 0), (-1, -1), pad), ('BOTTOMPADDING', (0, 0), (-1, -1), pad)]
    if head: style.append(('BACKGROUND', (0, 0), (-1, 0), SOFT))
    t.setStyle(TableStyle(style))
    return t

def paras(items):
    out = []
    for it in items:
        if it.startswith('- '): out.append(Paragraph(it[2:], ST['bullet'], bulletText='•'))
        else: out.append(Paragraph(it, ST['body']))
    return out

def pdf_doc(path, x):
    kind_word = {'P': 'POLICY', 'M': 'MANUAL'}['M' if '-MAN-' in x['no'] else 'P']
    s = [Paragraph(kind_word, ST['kicker']), Paragraph(x['title'], ST['h1']), Spacer(1, 6)]
    ctl = [['Document no.', x['no'], 'Version', x['version']], ['Owner', x['dept'], 'Effective', x['eff']],
           ['Prepared by', x['prepared'], 'Approved by', 'Management Committee']]
    if x['review']: ctl.append(['Next review', x['review'], 'Status', 'Approved'])
    t = grid(ctl, [27 * mm, 60 * mm, 25 * mm, 62 * mm], head=False)
    t.setStyle(TableStyle([('BACKGROUND', (0, 0), (0, -1), SOFT), ('BACKGROUND', (2, 0), (2, -1), SOFT)]))
    s += [t, Spacer(1, 8)]
    for n, (head, items) in enumerate(x['sections'], 1):
        block = [Paragraph(f'{n}. {head}', ST['h2'])]
        for it in items:
            block += [grid(x['table'], [12 * mm, 70 * mm, 55 * mm, 37 * mm]), Spacer(1, 4)] if it == 'TABLE' else paras([it])
        s.append(KeepTogether(block[:2])); s += block[2:]   # a heading never ends a page alone
    s.append(KeepTogether([Paragraph(f'{len(x["sections"]) + 1}. Revision history', ST['h2']),
                           grid([['Version', 'Date', 'Change']] + [list(r) for r in x['history']], [22 * mm, 38 * mm, 114 * mm])]))
    build_pdf(path, f'{x["no"]}  |  {x["title"]}  |  v{x["version"]}', s)

def pdf_memo(path, x):
    s = [Paragraph('MEMORANDUM', ST['kicker']), Spacer(1, 4)]
    t = grid([['To', x['to']], ['From', x['frm']], ['Date', x['date']], ['Subject', x['subject']], ['Reference', x['ref']]], [27 * mm, 147 * mm], head=False)
    t.setStyle(TableStyle([('BACKGROUND', (0, 0), (0, -1), SOFT)]))
    s += [t, Spacer(1, 14)]
    for p in x['body']:
        s += [grid(x['table'], [30 * mm, 26 * mm, 80 * mm, 38 * mm]), Spacer(1, 8)] if p == 'TABLE' else [Paragraph(p, ST['body'])]
    s += [Spacer(1, 18), Paragraph(x['frm'], ST['cellb']), Paragraph(COMPANY, ST['small'])]
    build_pdf(path, f'{x["ref"]}  |  {x["title"]}', s)

def pdf_access(path, x):
    s = [Paragraph('FORM', ST['kicker']), Paragraph(x['title'], ST['h1']),
         Paragraph(f'{x["no"]}  |  Version {x["version"]}  |  Send the signed form to IT (helpdesk@stratastaff.example). Allow 2 working days.', ST['small']), Spacer(1, 10)]
    blank = lambda rows: grid(rows, [55 * mm, 119 * mm], head=False, pad=5)
    s += [Paragraph('1. Requester', ST['h2']), blank([['Full name', ''], ['Employee ID', ''], ['Department / Team', ''], ['Position', ''], ['Start date of access', '']])]
    s += [Paragraph('2. Access needed', ST['h2']), grid([['System', 'Access level (read / edit / admin)', 'New / change / remove'],
          ['Email and calendar', '', ''], ['VPN', '', ''], ['CRM', '', ''], ['Client system: ____________', '', ''], ['Shared drive: ____________', '', '']], [64 * mm, 62 * mm, 48 * mm], pad=5)]
    s += [Paragraph('3. Reason', ST['h2']), grid([['Why is this access needed?', '']], [55 * mm, 119 * mm], head=False, pad=16)]
    s += [Paragraph('4. Approval', ST['h2']), grid([['', 'Name', 'Signature', 'Date'], ['Manager', '', '', ''], ['Data owner (client systems)', '', '', '']], [50 * mm, 50 * mm, 44 * mm, 30 * mm], pad=8)]
    s.append(KeepTogether([Paragraph('5. IT use only', ST['h2']), blank([['Ticket no.', ''], ['Done by / date', ''], ['Notes', '']])]))
    build_pdf(path, f'{x["no"]}  |  {x["title"]}  |  v{x["version"]}', s)

# ---------- Word forms ----------
def docx_base(x):
    d = docx.Document()
    sec = d.sections[0]; sec.left_margin = sec.right_margin = Cm(2); sec.top_margin = Cm(1.6)
    st = d.styles['Normal']; st.font.name = 'Calibri'; st.font.size = Pt(10.5)
    hdr = sec.header.paragraphs[0]; hdr.add_run().add_picture(LOGO, width=Cm(4))
    hdr.add_run(f'\t\t{x["no"]}  |  v{x["version"]}').font.size = Pt(8)
    ftr = sec.footer.paragraphs[0]; r = ftr.add_run(f'{COMPANY} - Internal use only. Keep a copy for your records.'); r.font.size = Pt(8); r.font.color.rgb = RGBColor(0x78, 0x77, 0x74)
    k = d.add_paragraph(); kr = k.add_run('FORM'); kr.bold = True; kr.font.size = Pt(9); kr.font.color.rgb = RGBColor(0x09, 0x4B, 0xC1)
    t = d.add_paragraph(); tr = t.add_run(x['title'].replace(' (old)', '')); tr.bold = True; tr.font.size = Pt(18)
    return d

def docx_section(d, title):
    p = d.add_paragraph(); r = p.add_run(title); r.bold = True; r.font.size = Pt(12); r.font.color.rgb = RGBColor(0x09, 0x4B, 0xC1)

def docx_fields(d, rows, cols=2):
    t = d.add_table(rows=0, cols=cols); t.style = 'Table Grid'
    for row in rows:
        cells = t.add_row().cells
        for i, v in enumerate(row): cells[i].text = v
        cells[0].paragraphs[0].runs[0].bold = True
    d.add_paragraph()
    return t

def docx_leave(path, x):
    d = docx_base(x)
    if x.get('old'):
        p = d.add_paragraph(); r = p.add_run('SUPERSEDED: use the current Leave Request Form (SS-HR-FRM-001) in PPS.'); r.bold = True; r.font.color.rgb = RGBColor(0xB0, 0x2A, 0x37)
    d.add_paragraph('File at least 10 working days before your leave (emergency leave: within 2 working days after you return). See the Annual Leave Policy.')
    docx_section(d, '1. Employee')
    docx_fields(d, [['Full name', ''], ['Employee ID', ''], ['Department / Team', ''], ['Position', '']])
    docx_section(d, '2. Leave requested')
    docx_fields(d, [['Type of leave', '[ ] Annual   [ ] Sick   [ ] Emergency   [ ] Bereavement   [ ] Other: ________'], ['From (date)', ''], ['To (date)', ''],
                    ['Number of working days', ''], ['Reason (optional)', ''], ['Work handed over to', '']])
    docx_section(d, '3. Approval')
    docx_fields(d, [['', 'Name', 'Signature', 'Date'], ['Employee', '', '', ''], ['Manager', '', '', ''], ['HR (balance checked)', '', '', '']], cols=4)
    d.add_paragraph('HR use only:  Leave balance before ______   after ______   Encoded by ______')
    d.save(path)

def docx_ot(path, x):
    d = docx_base(x)
    d.add_paragraph('Overtime must be approved by your manager before it is worked. File this form within 3 working days after the overtime (Overtime and Holiday Pay Policy).')
    docx_section(d, '1. Employee')
    docx_fields(d, [['Full name', ''], ['Employee ID', ''], ['Department / Team', '']])
    docx_section(d, '2. Overtime worked')
    docx_fields(d, [['Date', 'Start', 'End', 'Hours', 'Day type (regular / rest day / holiday)'], ['', '', '', '', ''], ['', '', '', '', ''], ['', '', '', '', '']], cols=5)
    docx_fields(d, [['Reason for overtime', ''], ['Client / account', ''], ['Pre-approved by (name)', '']])
    docx_section(d, '3. Approval')
    docx_fields(d, [['', 'Name', 'Signature', 'Date'], ['Employee', '', '', ''], ['Manager', '', '', ''], ['Payroll', '', '', '']], cols=4)
    d.save(path)

def docx_hwa(path, x):
    d = docx_base(x)
    d.add_paragraph('Complete this checklist with IT before starting hybrid or remote work, and every 12 months after. Attach a photo of your workspace and a speed test screenshot.')
    docx_section(d, '1. Employee')
    docx_fields(d, [['Full name', ''], ['Department / Team', ''], ['Home address (city)', '']])
    docx_section(d, '2. Checklist')
    docx_fields(d, [['Item', 'Requirement', 'Pass / Fail', 'Notes'],
        ['Internet speed', 'At least 25 Mbps down / 10 Mbps up (attach screenshot)', '', ''],
        ['Backup internet', 'Mobile data or a second line', '', ''],
        ['Power backup', 'UPS or power bank for at least 1 hour', '', ''],
        ['Quiet workspace', 'Door or room with little background noise', '', ''],
        ['Desk and chair', 'Proper desk and supportive chair', '', ''],
        ['Lighting', 'Face clearly visible on camera', '', ''],
        ['Privacy', 'Screen not visible to others; locked storage for papers', '', ''],
        ['Headset', 'Company-issued noise-cancelling headset', '', '']], cols=4)
    docx_section(d, '3. Result')
    docx_fields(d, [['', 'Name', 'Signature', 'Date'], ['Employee', '', '', ''], ['IT assessor', '', '', ''], ['Manager', '', '', '']], cols=4)
    d.add_paragraph('Result:  [ ] Approved   [ ] Approved with conditions   [ ] Not approved')
    d.save(path)

# ---------- Excel forms ----------
def xlsx_expense(path, x):
    wb = xlsxwriter.Workbook(path); ws = wb.add_worksheet('Claim')
    wb.set_properties({'title': x['title'], 'author': COMPANY})
    f = lambda **k: wb.add_format({'font_name': 'Calibri', 'font_size': 10, **k})
    title, lab, box, head, money, tot = f(bold=True, font_size=16), f(bold=True), f(border=1), f(bold=True, bg_color='#F3F5F9', border=1), f(border=1, num_format='#,##0.00'), f(bold=True, border=1, num_format='#,##0.00', bg_color='#F3F5F9')
    ws.set_column('A:A', 12); ws.set_column('B:B', 16); ws.set_column('C:C', 38); ws.set_column('D:D', 14); ws.set_column('E:E', 12); ws.set_column('F:F', 16)
    ws.insert_image('A1', LOGO, {'x_scale': .16, 'y_scale': .16}); ws.set_row(0, 40)
    ws.write('A3', x['title'], title); ws.write('F3', f'{x["no"]}  v{x["version"]}', f(font_color='#787774'))
    ws.write('A4', 'Submit with receipts (photos accepted) within 30 days. See the Expense Reimbursement Policy.', f(italic=True, font_color='#787774'))
    for i, (k, v) in enumerate([('Employee name', ''), ('Employee ID', ''), ('Department', ''), ('Cost center / client', '')]):
        ws.write(5 + i, 0, k, lab); ws.merge_range(5 + i, 1, 5 + i, 3, v, box)
    ws.write_row(10, 0, ['Date', 'Category', 'Description', 'Amount (PHP)', 'Receipt? (Y/N)', 'Approved amount'], head)
    for r in range(11, 23): ws.write_row(r, 0, ['', '', '', None, '', None], box); ws.write_blank(r, 3, None, money); ws.write_blank(r, 5, None, money)
    ws.data_validation(11, 1, 22, 1, {'validate': 'list', 'source': ['Meals', 'Transport', 'Mileage', 'Supplies', 'Communication', 'Other']})
    ws.data_validation(11, 4, 22, 4, {'validate': 'list', 'source': ['Y', 'N']})
    ws.write(23, 2, 'Total', head); ws.write_formula(23, 3, '=SUM(D12:D23)', tot); ws.write_formula(23, 5, '=SUM(F12:F23)', tot)
    ws.write_row(26, 0, ['', 'Name', 'Signature', 'Date'], head)
    for i, who in enumerate(['Employee', 'Manager', 'Finance']): ws.write_row(27 + i, 0, [who, '', '', ''], box)
    ws.set_landscape(); ws.fit_to_pages(1, 1); ws.set_footer(f'&L{COMPANY} - Internal use only&R{x["no"]}')
    wb.close()

def xlsx_golive(path, x):
    wb = xlsxwriter.Workbook(path); ws = wb.add_worksheet('Go-live')
    wb.set_properties({'title': x['title'], 'author': COMPANY})
    f = lambda **k: wb.add_format({'font_name': 'Calibri', 'font_size': 10, 'text_wrap': True, 'valign': 'top', **k})
    title, head, box, sec = f(bold=True, font_size=16, text_wrap=False), f(bold=True, bg_color='#F3F5F9', border=1), f(border=1), f(bold=True, font_color='#094BC1', bg_color='#E7F0FB', border=1)
    ws.set_column('A:A', 6); ws.set_column('B:B', 50); ws.set_column('C:C', 18); ws.set_column('D:D', 13); ws.set_column('E:E', 14); ws.set_column('F:F', 28)
    ws.insert_image('A1', LOGO, {'x_scale': .16, 'y_scale': .16}); ws.set_row(0, 40)
    ws.write('A3', x['title'], title); ws.write('F3', f'{x["no"]}  v{x["version"]}', f(font_color='#787774'))
    ws.write('A5', 'Client', f(bold=True)); ws.merge_range('B5:C5', '', box); ws.write('D5', 'Go-live date', f(bold=True)); ws.merge_range('E5:F5', '', box)
    ws.write_row(6, 0, ['#', 'Task', 'Owner', 'Due', 'Status', 'Notes'], head)
    groups = [('Contract and setup', [('Signed contract and SOW received', 'Sales'), ('Client contacts and escalation list confirmed', 'Onboarding'), ('Billing details set up', 'Finance')]),
              ('People', [('Team hired or assigned', 'HR'), ('Client-specific training completed', 'Training'), ('Team Lead named', 'Client Success')]),
              ('Systems', [('Client system accounts created', 'IT'), ('VPN and security checks passed', 'IT'), ('Test tickets / transactions done', 'Onboarding')]),
              ('Go-live', [('Go-live call held with the client', 'Onboarding'), ('First-week check-ins scheduled', 'Client Success'), ('Handover to Client Success signed', 'Onboarding')])]
    r, n = 7, 1
    for g, tasks in groups:
        ws.merge_range(r, 0, r, 5, g, sec); r += 1
        for t, owner in tasks:
            ws.write_row(r, 0, [n, t, owner, '', 'Not started', ''], box); r += 1; n += 1
    ws.data_validation(8, 4, r, 4, {'validate': 'list', 'source': ['Not started', 'In progress', 'Done', 'Blocked']})
    ws.conditional_format(8, 4, r, 4, {'type': 'cell', 'criteria': '==', 'value': '"Done"', 'format': wb.add_format({'bg_color': '#E6F3EC', 'font_color': '#1C6B45'})})
    ws.conditional_format(8, 4, r, 4, {'type': 'cell', 'criteria': '==', 'value': '"Blocked"', 'format': wb.add_format({'bg_color': '#FBE9EB', 'font_color': '#9B2C3A'})})
    ws.write(r + 1, 1, 'Tasks done', f(bold=True)); ws.write_formula(r + 1, 2, f'=COUNTIF(E9:E{r},"Done")&" of {n - 1}"', f(bold=True))
    ws.set_landscape(); ws.fit_to_pages(1, 0); ws.set_footer(f'&L{COMPANY} - Internal use only&R{x["no"]}')
    wb.close()

# ---------- run ----------
MAKERS = {'pdf': ('pdf', pdf_doc), 'memo': ('pdf', pdf_memo), 'pdf_access': ('pdf', pdf_access), 'docx_leave': ('docx', docx_leave),
          'docx_ot': ('docx', docx_ot), 'docx_hwa': ('docx', docx_hwa), 'xlsx_expense': ('xlsx', xlsx_expense), 'xlsx_golive': ('xlsx', xlsx_golive)}

if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    manifest = {}
    for vid, x in sorted(DOCS.items()):
        ext, make = MAKERS[x['kind']]
        path = os.path.join(OUT, f'{vid}.{ext}')
        make(path, x)
        manifest[vid] = {'file': f'{vid}.{ext}', 'name': f'{x["title"]} v{x["version"]}.{ext}'}
    with open(os.path.join(OUT, 'manifest.json'), 'w', encoding='utf-8') as fh: json.dump(manifest, fh, indent=1)
    print(f'{len(manifest)} files in {OUT}')
