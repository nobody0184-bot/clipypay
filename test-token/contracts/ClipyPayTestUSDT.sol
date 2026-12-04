// SPDX-License-Identifier: MIT
pragma solidity 0.8.26;

import {ERC20} from "@openzeppelin/contracts/token/ERC20/ERC20.sol";
import {Ownable} from "@openzeppelin/contracts/access/Ownable.sol";

/// @notice Unofficial ClipyPay integration-test token, not official USDT.
contract ClipyPayTestUSDT is ERC20, Ownable {
    uint256 public constant SUPPORTED_CHAIN_ID = 97;

    error UnsupportedChainId(uint256 actualChainId);

    constructor(address initialOwner)
        ERC20("ClipyPay Test USDT", "cUSDT")
        Ownable(initialOwner)
    {
        _requireBscTestnet();
    }

    function decimals() public pure override returns (uint8) {
        return 18;
    }

    function mint(address to, uint256 amount) external onlyOwner {
        _requireBscTestnet();
        _mint(to, amount);
    }

    function _requireBscTestnet() private view {
        if (block.chainid != SUPPORTED_CHAIN_ID) {
            revert UnsupportedChainId(block.chainid);
        }
    }
}
