import assert from "node:assert/strict";
import { enquiryErrorMessage, submitEnquiry, trackGenerateLead } from "../src/enquiry.js";

const calls = [];

function mockFetch(response) {
  return async (url, options) => {
    calls.push({ url, options });
    return response;
  };
}

globalThis.fetch = mockFetch({
  ok: true,
  json: async () => ({ ok: true }),
});

assert.equal(await submitEnquiry("/api/send-contact", { name: "Test" }), true);
assert.equal(calls.length, 1);
assert.equal(calls[0].url, "/api/send-contact");
assert.equal(JSON.parse(calls[0].options.body).name, "Test");

globalThis.fetch = mockFetch({
  ok: true,
  json: async () => ({ ok: false }),
});
assert.equal(await submitEnquiry("/api/send-contact", { name: "Test" }), false);

globalThis.fetch = mockFetch({
  ok: false,
  json: async () => ({ error: "Failed to send email" }),
});
assert.equal(await submitEnquiry("/api/send-lead", { name: "Test" }), false);

globalThis.fetch = async () => {
  throw new Error("network down");
};
await assert.rejects(() => submitEnquiry("/api/send-contact", { name: "Test" }));

const events = [];
globalThis.window = {
  gtag: (...args) => events.push(args),
};
trackGenerateLead("contact_form");
assert.deepEqual(events, [["event", "generate_lead", { method: "contact_form" }]]);
assert.equal(JSON.stringify(events).includes("@"), false);
assert.match(enquiryErrorMessage(), /allen@oviatech\.com/);
assert.doesNotMatch(enquiryErrorMessage(), /gmail\.com/);

console.log("Enquiry delivery tests passed without sending email.");
