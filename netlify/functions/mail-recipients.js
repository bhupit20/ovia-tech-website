const PRIMARY_RECIPIENTS = [
  "oviatech.ca@gmail.com",
  "bhupindersinght20@gmail.com",
];
const ADDITIONAL_RECIPIENTS = ["allen@oviatech.com"];

function uniqueEmails(list) {
  return [...new Set(list.filter(Boolean).map((value) => String(value).trim()).filter(Boolean))];
}

function enquiryRecipients(adminEmail) {
  return {
    primary: uniqueEmails(PRIMARY_RECIPIENTS),
    additional: uniqueEmails(ADDITIONAL_RECIPIENTS),
    all: uniqueEmails([...PRIMARY_RECIPIENTS, ...ADDITIONAL_RECIPIENTS, adminEmail]),
  };
}

async function deliverEnquiry(sendMail, message, adminEmail) {
  const recipients = enquiryRecipients(adminEmail);
  await sendMail({ ...message, to: recipients.primary.join(", ") });
  try {
    await sendMail({ ...message, to: recipients.additional.join(", ") });
  } catch (err) {
    console.error("Additional enquiry recipient send failed:", err && err.message);
  }
  return recipients;
}

module.exports = {
  PRIMARY_RECIPIENTS,
  ADDITIONAL_RECIPIENTS,
  enquiryRecipients,
  deliverEnquiry,
};
