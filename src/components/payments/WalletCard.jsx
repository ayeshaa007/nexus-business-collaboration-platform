import React, { useState } from 'react';
import {
  Wallet,
  ArrowUpRight,
  ArrowDownLeft,
  Eye,
  EyeOff,
  Lock,
} from 'lucide-react';
import { Button } from '../ui/Button';
import { formatWalletMoney } from '../../utils/payments';

export const WalletCard = ({
  wallet,
  currencies = [],
  onCurrencyChange,
  onDeposit,
  onWithdraw,
  isLoading = false,
}) => {
  const [balanceVisible, setBalanceVisible] = useState(true);
  const currency = wallet?.currency || 'USD';
  const fmt = (value) => formatWalletMoney(value, currency);

  return (
    <div
      className="relative rounded-2xl overflow-hidden text-white"
      style={{
        background: 'linear-gradient(135deg, #1e3a8a 0%, #1d4ed8 50%, #0d9488 100%)',
        minHeight: 200,
      }}
    >
      <div className="absolute -top-10 -right-10 w-40 h-40 rounded-full bg-white/5" />
      <div className="absolute -bottom-12 -left-8 w-48 h-48 rounded-full bg-white/5" />

      <div className="relative p-6 space-y-4">
        <div className="flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <Wallet size={20} className="text-white/80" />
            <span className="text-sm font-medium text-white/80">Nexus Wallet</span>
            <span className="rounded-full bg-amber-300/20 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-100">
              Simulated
            </span>
          </div>
          <div className="flex items-center gap-2">
            {currencies.length > 0 && (
              <select
                aria-label="Wallet currency"
                className="rounded-md border border-white/20 bg-white/10 px-2 py-1 text-xs text-white focus:outline-none"
                value={currency}
                onChange={(event) => onCurrencyChange?.(event.target.value)}
                disabled={isLoading}
              >
                {currencies.map((item) => (
                  <option key={item} value={item} className="text-gray-900">
                    {item}
                  </option>
                ))}
              </select>
            )}
            <button
              onClick={() => setBalanceVisible((previous) => !previous)}
              className="p-1.5 bg-white/10 hover:bg-white/20 rounded-full transition-colors"
              aria-label={balanceVisible ? 'Hide balances' : 'Show balances'}
            >
              {balanceVisible ? <EyeOff size={15} /> : <Eye size={15} />}
            </button>
          </div>
        </div>

        <div>
          <p className="text-xs text-white/60 mb-1">Available Balance</p>
          <p className="text-3xl font-bold tracking-tight">
            {isLoading ? 'Loading…' : balanceVisible ? fmt(wallet?.balance ?? 0) : '•••••••'}
          </p>
        </div>

        <div className="grid grid-cols-2 gap-2">
          <div className="rounded-lg bg-white/10 px-3 py-2">
            <p className="flex items-center gap-1 text-[11px] text-white/60">
              <Lock size={11} /> Reserved
            </p>
            <p className="text-sm font-semibold text-yellow-200">
              {balanceVisible ? fmt(wallet?.reserved ?? 0) : '•••••'}
            </p>
          </div>
          <div className="rounded-lg bg-white/10 px-3 py-2">
            <p className="text-[11px] text-white/60">Total</p>
            <p className="text-sm font-semibold text-white">
              {balanceVisible ? fmt(wallet?.total ?? 0) : '•••••'}
            </p>
          </div>
        </div>

        <div className="flex flex-wrap gap-2 pt-1">
          <Button
            size="sm"
            className="min-w-[45%] flex-1 bg-white/20 hover:bg-white/30 text-white border-0"
            leftIcon={<ArrowDownLeft size={14} />}
            onClick={onDeposit}
            disabled={!wallet?.permissions?.deposit}
          >
            Simulated deposit
          </Button>
          <Button
            size="sm"
            className="min-w-[45%] flex-1 bg-white/20 hover:bg-white/30 text-white border-0"
            leftIcon={<ArrowUpRight size={14} />}
            onClick={onWithdraw}
            disabled={!wallet?.permissions?.withdraw}
          >
            Simulated withdrawal
          </Button>
        </div>
      </div>
    </div>
  );
};
