const svg = {
	viewBox: '0 0 24 24',
	fill: 'none',
	stroke: 'currentColor',
	strokeWidth: 1.5,
	strokeLinecap: 'round',
	strokeLinejoin: 'round',
	'aria-hidden': true,
	focusable: false,
};

export const CompareIcon = ( props ) => (
	<svg { ...svg } { ...props }>
		<path d="M23 4v6h-6M1 20v-6h6M3.51 9a9 9 0 0 1 14.83-3.35L23 10M20.49 15a9 9 0 0 1-14.83 3.35L1 14" />
	</svg>
);

export const CheckIcon = () => (
	<svg { ...svg }>
		<path d="M20 6L9 17l-5-5" />
	</svg>
);

export const CloseIcon = () => (
	<svg { ...svg } strokeWidth={ 2 }>
		<path d="M18 6L6 18M6 6l12 12" />
	</svg>
);
