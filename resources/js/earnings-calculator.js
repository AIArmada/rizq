const clamp = (value, min, max) => {
    const number = Number(value);

    return Number.isFinite(number) ? Math.max(min, Math.min(max, number)) : min;
};

export const earningsCalculator = () => ({
    monthlyReferrals: 25,
    averageOrderValue: 180,

    get estimatedEarnings() {
        const referrals = clamp(this.monthlyReferrals, 5, 100);
        const orderValue = clamp(this.averageOrderValue, 25, 2000);

        return 'RM ' + Math.round(referrals * orderValue / 10).toLocaleString('en-MY');
    },
});
