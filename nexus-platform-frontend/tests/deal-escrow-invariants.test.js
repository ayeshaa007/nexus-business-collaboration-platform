import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dealAmountLabel, dealFinancialTermsLocked } from '../src/utils/deals.js';
import { isPartialEscrowAmount, parseMinorUnits } from '../src/utils/payments.js';

const read = (relativePath) =>
  readFileSync(new URL(`../src/${relativePath}`, import.meta.url), 'utf8');

const dealDetailsModal = read('components/deals/DealDetailsModal.jsx');
const escrowDetailsModal = read('components/payments/EscrowDetailsModal.jsx');
const escrowCard = read('components/payments/EscrowCard.jsx');
const createEscrowModal = read('components/payments/CreateEscrowModal.jsx');
const fundingDealFlow = read('components/payments/FundingDealFlow.jsx');
const paymentsPage = read('pages/payments/PaymentsPage.jsx');
const apiModels = read('utils/apiModels.js');

test('deal financial terms lock from acceptance onward or when the backend flags an escrow', () => {
  assert.equal(dealFinancialTermsLocked({ status: 'proposed' }), false);
  assert.equal(dealFinancialTermsLocked({ status: 'negotiation' }), false);
  assert.equal(dealFinancialTermsLocked({ status: 'accepted' }), true);
  assert.equal(dealFinancialTermsLocked({ status: 'proposed', financialTermsLocked: true }), true);
});

test('deal amount labels distinguish accepted terms from proposed terms', () => {
  assert.equal(dealAmountLabel({ status: 'proposed' }), 'Proposed amount');
  assert.equal(dealAmountLabel({ status: 'negotiation' }), 'Proposed amount');
  assert.equal(dealAmountLabel({ status: 'accepted' }), 'Accepted amount');
});

test('partial escrow detection uses integer minor units and rejects malformed input', () => {
  assert.equal(parseMinorUnits('400.00'), 40000);
  assert.equal(parseMinorUnits('1000'), 100000);
  assert.equal(parseMinorUnits('1.2'), 120);
  assert.equal(parseMinorUnits('12.345'), null);
  assert.equal(parseMinorUnits('not-money'), null);

  assert.equal(isPartialEscrowAmount('400.00', '1000.00'), true);
  assert.equal(isPartialEscrowAmount('1.00', '1000.00'), true);
  assert.equal(isPartialEscrowAmount('1000.00', '1000.00'), false);
  assert.equal(isPartialEscrowAmount('1200.00', '1000.00'), false);
  assert.equal(isPartialEscrowAmount('0.00', '1000.00'), false);
});

test('deal details form disables locked financial fields and explains why', () => {
  assert.match(dealDetailsModal, /dealFinancialTermsLocked/);
  assert.match(dealDetailsModal, /Financial terms are locked/);
  assert.match(dealDetailsModal, /The accepted amount and currency cannot be changed/);
  assert.match(dealDetailsModal, /if \(!financialTermsLocked\) \{/);
  assert.match(dealDetailsModal, /payload\.proposedAmount/);
  assert.match(dealDetailsModal, /payload\.currency/);
  assert.ok(
    (dealDetailsModal.match(/disabled=\{financialTermsLocked(?:\s*\|\|\s*isSaving)?\}/g) || [])
      .length >= 2,
    'both proposed amount and currency controls must be disabled when locked',
  );
  assert.match(dealDetailsModal, /Locked after acceptance or once an escrow exists/);
});

test('escrow displays clearly separate deal amount from escrow amount', () => {
  assert.match(escrowDetailsModal, /'Escrow amount'/);
  assert.match(escrowDetailsModal, /'Deal amount \(accepted\)'/);
  assert.match(escrowDetailsModal, /escrow\.isPartial/);
  assert.match(escrowDetailsModal, /Partial escrow:/);
  assert.match(escrowDetailsModal, /Partial escrow amount/);

  assert.match(escrowCard, /Escrow amount/);
  assert.match(escrowCard, /escrow\.isPartial \? 'Partial escrow' : 'Full escrow'/);
  assert.match(escrowCard, /accepted deal amount/);
});

test('create escrow modal labels partial escrows without implying they equal the deal amount', () => {
  assert.match(createEscrowModal, /isPartialEscrowAmount/);
  assert.match(createEscrowModal, /Partial escrows are allowed/);
  assert.match(createEscrowModal, /This creates a partial escrow/);
  assert.match(createEscrowModal, /accepted deal\s+amount remains/);
});

test('escrow flow labels the shown total as an escrow amount', () => {
  assert.match(fundingDealFlow, /totalAmountLabel = 'Escrow amount'/);
  assert.match(fundingDealFlow, /\{totalAmountLabel\}: \{totalAmount\}/);
  assert.match(paymentsPage, /Partial escrow amount/);
});

test('frontend models preserve backend lock and partial escrow flags', () => {
  assert.match(apiModels, /financialTermsLocked:/);
  assert.match(apiModels, /isPartial: Boolean\(escrow\.isPartial\)/);
});

test('deal documents only show unlink when the backend marks the document unlinkable', () => {
  assert.match(dealDetailsModal, /\{document\.canUnlink && \(/);
  assert.equal((dealDetailsModal.match(/deal\.permissions\?\.linkDocument && \(/g) || []).length, 1);
  assert.match(apiModels, /\.\.\.document/);
});
