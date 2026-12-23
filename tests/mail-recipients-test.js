const assert = require("node:assert/strict");
const { enquiryRecipients, deliverEnquiry } = require("../netlify/functions/mail-recipients");

async function run() {
  const recipients = enquiryRecipients("allen@oviatech.com");
  assert.deepEqual(recipients.primary, [
    "oviatech.ca@gmail.com",
    "bhupindersinght20@gmail.com",
  ]);
  assert.deepEqual(recipients.additional, ["allen@oviatech.com"]);
  assert.deepEqual(recipients.all, [
    "oviatech.ca@gmail.com",
    "bhupindersinght20@gmail.com",
    "allen@oviatech.com",
  ]);

  const calls = [];
  await deliverEnquiry(async (message) => {
    calls.push(message.to);
  }, { subject: "Mock enquiry" }, "allen@oviatech.com");

  assert.equal(calls.length, 2);
  assert.equal(calls[0], "oviatech.ca@gmail.com, bhupindersinght20@gmail.com");
  assert.equal(calls[1], "allen@oviatech.com");

  const failCalls = [];
  await deliverEnquiry(async (message) => {
    failCalls.push(message.to);
    if (message.to === "allen@oviatech.com") {
      throw new Error("mock additional failure");
    }
  }, { subject: "Mock enquiry" }, "allen@oviatech.com");

  assert.deepEqual(failCalls, [
    "oviatech.ca@gmail.com, bhupindersinght20@gmail.com",
    "allen@oviatech.com",
  ]);

  console.log("All Netlify recipient tests passed without sending email.");
}

run().catch((err) => {
  console.error(err);
  process.exit(1);
});
